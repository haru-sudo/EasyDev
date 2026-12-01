# Setup guide (for the admin team)

From uploading EasyDev to a server until your members can use it. ([日本語](ja/setup.md))

## 0. What you need

| Item | Used for |
|---|---|
| An HTTPS server running PHP 8.2+ | EasyDev itself |
| A Claude API key | The AI. Usage is billed to the key's account |
| A GitHub account with admin rights on the target repositories | Creating and installing the GitHub App |
| (Optional) Admin rights on a Slack workspace | DMs and Sign in with Slack |

## 1. Install

1. Put the repository contents on the server, in one of two ways:
   - **Deploy with GitHub Actions (recommended)**: add the Secrets / Variables listed under "Deploy" in the README and push to `main`. Actions installs `vendor/` and uploads it too.
   - **By hand**: upload a `git clone` (or GitHub's "Download ZIP"), then run `composer install --no-dev` in that folder.
2. Point the document root at `server/public` if your host allows it.
   - Otherwise upload the whole folder, e.g. to `public_html/easydev/`, and use `https://example.com/easydev/`. The root `.htaccess` blocks everything except `server/public/`.
3. Make sure PHP can write to `server/storage` (permissions 700 or 755).
4. Open the URL and complete the setup screen (first admin account and database).
   - SQLite (recommended): nothing to configure; the file is created at `server/storage/easydev.sqlite`.
   - MySQL / MariaDB: enter the database created in your host's control panel; use utf8mb4.

> `server/storage/config.php` holds the encryption key (`app_secret`). **If you delete or change it, stored API keys can no longer be read.** Keep a backup.

### PHP settings

- `max_execution_time` should cover one AI reply (300 seconds or more is a good target). EasyDev tries `set_time_limit(0)`, but some hosts do not allow it; if a reply is cut off, members see "Try again".
- `.htaccess` turns off output buffering and gzip for the live AI stream. This normally works on LiteSpeed / nginx-fronted hosts too. `user.ini` contains example PHP settings you can copy to `.user.ini`.

## 2. Claude API (Admin → AI)

1. Create an API key at [platform.claude.com](https://platform.claude.com/).
2. Paste it, **Save**, then **Test connection**.
3. Choose the model and effort.

| Model | Good for |
|---|---|
| Claude Opus 5.5 (default) | The most capable; complex changes |
| Claude Sonnet 5.5 | Faster and cheaper; enough for everyday changes |
| Claude Haiku 5.5 | Very cheap; small text fixes |

Keep "Retry automatically on another model when a request is declined" on (applies to Opus 5.5, Sonnet 5.5 and Fable 5.2). Set the daily token limit here, or for everyone under **Admin → Users**.

## 3. GitHub (Admin → GitHub & repositories)

### Recommended: create the GitHub App in one click

1. For organisation repositories, enter the organisation name (leave blank for a personal account).
2. **Create the GitHub App** → confirm on GitHub.
3. GitHub then shows the **Install** page: choose the repositories EasyDev may work on.
4. Back in EasyDev, press **Register** next to each repository.

The App gets: Contents (read & write), Pull requests (read & write), Issues, Checks, Commit statuses and Metadata (read). Webhooks: `pull_request`, `pull_request_review`, `pull_request_review_comment`, `issue_comment`, `check_suite`, `check_run`, `status`.

### Using an existing GitHub App

Open **Configure an existing GitHub App manually** and enter the App ID, the private key (`.pem` contents) and the webhook secret. The webhook URL is shown on the page.

### Recommended on GitHub

- Protect `main` (pull requests required, at least one approval).
- Run tests/builds with GitHub Actions; EasyDev shows their result as "automated checks".

### Per-repository settings

| Setting | Meaning |
|---|---|
| Base branch | Where pull requests go (default: the repository's default branch) |
| Description for members | Shown on the "New change" page |
| Instructions for the AI | Coding rules and cautions; added to the AI's system prompt |
| Protected paths | Paths the AI and the server refuse to change (globs, `**` allowed) |
| Preview settings | See [preview.md](preview.md) |
| Visible to members | Turn off to hide the repository |

## 4. Login methods (Admin → Login methods)

For each provider: **Add login method** → register the shown redirect URL at the provider → enter the client ID / secret → **Enable**.

### Slack

1. You can reuse the notification app from step 5 (its manifest already includes Sign in with Slack).
2. Enter the Client ID / Client Secret from "Basic Information".
3. Enter the workspace ID (starts with `T`) to allow only that workspace.

### Google

1. [Google Cloud Console](https://console.cloud.google.com/) → APIs & Services → Credentials → OAuth client ID (Web application).
2. Add EasyDev's redirect URL to "Authorized redirect URIs".
3. To allow only your Google Workspace, enter its domain (e.g. `example.com`).

### Microsoft (Entra ID)

1. Microsoft Entra admin center → App registrations → add the redirect URI (Web).
2. Create a client secret under "Certificates & secrets".
3. Enter a tenant to allow only that organisation (blank = anyone, including personal accounts).

### Discord / GitHub / LINE / OpenID Connect

- Discord: Developer Portal → OAuth2. A server ID restricts login to its members.
- GitHub: Settings → Developer settings → OAuth Apps. An organisation name restricts login to its members.
- LINE: create a LINE Login channel at LINE Developers (email access needs a separate application).
- OpenID Connect: enter the discovery URL (`https://…/.well-known/openid-configuration`) of Keycloak, Auth0, etc.

### Approving users

New users are "pending" and the admin team gets a Slack DM. Approve them under **Admin → Users**, or turn on auto-approval under **Admin → Getting started**. You can also allow only certain email domains.

## 5. Slack notifications (Admin → Slack notifications)

1. Copy the manifest shown on the page.
2. [api.slack.com/apps](https://api.slack.com/apps) → **Create New App** → **From a manifest** → choose the workspace and paste it.
3. **Install to Workspace**.
4. Paste the **Bot User OAuth Token** (`xoxb-…`) from "OAuth & Permissions" into EasyDev and save.
5. **Send test DM to myself**.

Members are notified when: they submit, a review starts, changes are requested (with an excerpt), it is approved, it goes live, it will not go ahead, or automated checks fail.
The admin team is notified about: new review requests, new software requests, users waiting for approval, and failed automatic runs.

## 6. Cron (recommended)

Cron:

- moves "just send a request" and new-software tasks forward (so the AI keeps working after the page is closed),
- re-syncs open pull requests in case a webhook was missed,
- cleans up temporary files of finished tasks.

```bash
*/5 * * * * php /home/you/example.com/public_html/easydev/server/cron.php
```

> On PHP-FPM or LiteSpeed hosts, the AI starts working in the background as soon as a request is accepted. Without cron, it also moves forward while the request page is open.

## 7. Handling new software requests

New requests arrive as a Slack DM and under **Admin → New software** (with an AI-drafted spec).

1. **Open GitHub's create page** and create the repository. **Tick "Add a README file"** (the repository needs a first commit).
2. Install the GitHub App on it (not needed if the App has access to all repositories).
3. Register it under **GitHub & repositories**.
4. Back in **New software**, choose the repository and how to build it (the AI builds the first version automatically, or the requester builds it with the AI by chat), then **Start building**. You can edit the spec first.
5. The AI creates the first version (code, README, demo data, `.easydev.yml`) and opens a PR. Review and merge it.

## 8. Updating

1. With the deploy workflow, just update `main`. Otherwise `git pull` and run `composer install --no-dev` (`server/storage/` is kept).
2. Database migrations run automatically on the next page load.

> Back up `server/storage/` (settings and SQLite) before updating, just in case.
