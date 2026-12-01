<div align="center">

# EasyDev

**Let anyone on your team change your software by chatting — Claude prepares the pull request, your admins review it.**
Change requests · build-it-together with AI · new software requests · plain-language review status

[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-003B57?logo=sqlite&logoColor=white)](https://www.sqlite.org/)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)](https://react.dev/)
[![Claude](https://img.shields.io/badge/Claude_API-D97757?logo=anthropic&logoColor=white)](https://platform.claude.com/)
[![License: AGPL-3.0](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](LICENSE)

**[Try the demo](https://haru-sudo.github.io/EasyDev/)** (fictional data, runs entirely in your browser)

[日本語](README.ja.md)

</div>

---

## Overview

EasyDev is a web app that lets people who **cannot program** improve the systems their team shares — a website, a Slack bot, an internal tool.

Members describe what they want in everyday words ("make the news section stand out more"). Claude reads the GitHub repository, prepares the change and opens a **pull request**. Your **admin team** reviews and merges it on GitHub, exactly as before. **Members do not need GitHub accounts**, and the member-facing screens never use developer jargon.

It runs on PHP and SQLite, so **ordinary PHP shared hosting is enough** — no Docker, no shell commands on the server.

## Features

| Feature | What it does | Default |
|---|---|:-:|
| **Just send a request** | The member only writes a request. The AI prepares a proposal on the server and opens a PR; the admin team reviews, adjusts and merges it. | On |
| **Build it together** | The member chats with the AI. It explains a plan first and edits files only after "OK". Colour diffs and one-click undo. | On |
| **New software requests** | "Please build us …" via a form. The AI drafts a spec; once the admin team approves it and creates a repository, the AI builds the first version as a PR. | On |
| **In-browser previews** | Run the changed system inside the member's browser: web apps with demo data, Slack bots in a realistic simulated Slack, or an AI-drawn mock-up for systems that cannot run in a browser. | On |
| **Plain-language status** | Waiting for review / Changes requested / Approved / Live, plus automated checks — no "PR", "merge" or "branch". Review comments go to the AI with one click. | Always |
| **Guide for newcomers** | A "How it works" page explains the flow, the ways to ask, what each status means and the words they will see. | Always |
| **Slack DMs** | Submitted, changes requested, approved, live, checks failed… The admin team hears about new requests. | With Slack |
| **Login** | Slack, Google, Microsoft, Discord, GitHub, LINE, any OpenID Connect provider or password — chosen by the admin team, with workspace/domain restrictions and approval of new users. | Password |
| **Admin controls** | Repositories, protected paths, instructions for the AI, preview settings, daily usage limits (per person or for everyone), usage reports. | Always |
| **English / Japanese** | UI, notifications and AI replies follow each user's language. | Always |

## Demo

https://haru-sudo.github.io/EasyDev/ — a fictional team website.

- There is no server: the API is simulated in your browser (`web/src/demo/`). Changes are saved only in your browser; "Reset the demo" at the top restores the sample data.
- AI replies are canned (Claude is not called), and nothing is sent to GitHub or Slack.
- Submitted changes are approved and go live automatically after a few seconds (in real use the admin team does this on GitHub).
- GitHub Pages cannot provide the cross-origin isolation that live previews (WebContainer) need, so the demo shows mock-up previews only.

## How it works

```mermaid
graph LR
    M["Member<br/>browser"]
    A["Admin team<br/>browser · GitHub"]
    APP["EasyDev<br/>PHP + SQLite"]
    WC["WebContainer<br/>in-browser runtime"]
    CLAUDE["Claude API"]
    GH["GitHub<br/>(GitHub App)"]
    SLACK["Slack<br/>DMs"]
    IDP["Login<br/>Slack / Google / …"]

    M --> APP
    M --- WC
    A --> APP
    A -->|"review · merge"| GH
    APP -->|"AI calls (API key stays on the server)"| CLAUDE
    APP -->|"read · commit · open PR"| GH
    GH -->|"webhooks (review status)"| APP
    APP --> SLACK
    APP -->|"OpenID Connect / OAuth"| IDP
```

- **Build it together**: repository files, the AI's tools (read, search, edit, run commands) and previews run **in the member's browser** inside a [WebContainer](https://webcontainers.io/). The server only relays Claude API calls and talks to GitHub.
- **Just send a request / new software**: the AI works **on the server** with file tools only (no commands), one model call at a time, so it fits shared-hosting time limits. It moves forward while the request page is open, via cron, and (on PHP-FPM/LiteSpeed hosts) right after the request is accepted.
- Pull requests are authored by EasyDev's GitHub App bot, so the admin team can approve them with their own accounts. **EasyDev never merges.**

## Requirements

- PHP 8.2+ with `curl`, `openssl`, `sodium`, `mbstring`, and `pdo_sqlite` or `pdo_mysql`
- Apache or LiteSpeed (`.htaccess` with `mod_rewrite` and `mod_headers`) and HTTPS
- Composer dependencies (`vendor/`): run `composer install` on the server, or use the [deploy workflow](#deploy-github-actions)
- A [Claude](https://platform.claude.com/settings/keys) API key (usage-based, billed to that account)
- A GitHub account with admin rights on the repositories
- For live previews: desktop Chrome or Edge. Other browsers and phones can still send requests, chat, see mock-ups and follow reviews.

## Getting started

### Try it locally

```bash
git clone https://github.com/haru-sudo/EasyDev.git
```

```bash
cd EasyDev
```

```bash
composer install
```

```bash
php -S localhost:8000 dev/router.php
```

Open http://localhost:8000/ — the **setup screen** asks for the first admin account and the database.

### Put it on a server

1. Upload the repository contents to a web-visible folder (e.g. `public_html/easydev/`).
   - If you can point the (sub)domain's document root at `server/public`, do so.
   - If not, the root `.htaccess` blocks everything except `server/public/` (code, settings and data are not reachable).
2. Run `composer install --no-dev` in that folder (not needed with the [deploy workflow](#deploy-github-actions)).
3. Make `server/storage/` writable by PHP (settings, SQLite and sessions live there).
4. Open the URL and **immediately** create the admin account (until setup is finished, whoever opens the page first can create it).
5. Recommended: add a cron job. It moves "just send a request" tasks forward and catches up on missed webhooks.

   ```bash
   */5 * * * * php /home/you/example.com/public_html/easydev/server/cron.php
   ```

To deploy automatically on every push to `main`, see [Deploy](#deploy-github-actions).

### First settings

Log in as the admin and open **Admin → Getting started**; it lists the steps in order. Details: [docs/setup.md](docs/setup.md).

1. **AI**: paste a Claude API key and press "Test connection". Choose the model (default Claude Opus 5.5), effort and the daily limit per person.
2. **GitHub & repositories**: "Create the GitHub App" (one click) → install it on your repositories → register them in EasyDev. Per repository: instructions for the AI, protected paths and preview settings.
3. **Login methods**: add providers, register the shown redirect URL at each provider, enter the client ID/secret and enable.
4. **Slack notifications**: create the Slack app from the generated manifest, paste the bot token and send a test DM.

## Using EasyDev

### Members

Open **New change** and pick what fits:

| You want to… | Choose | What happens |
|---|---|---|
| get something fixed or added, without doing it yourself | Fix or extend an existing system → **Just send a request** | The AI prepares a proposal and submits it for review. Results arrive on screen and on Slack. |
| work on it yourself with the AI | Fix or extend an existing system → **Chat with the AI and build it yourself** | Plan → OK → edit → preview → submit for review |
| get new software | **Ask for new software** | The AI drafts a spec; after the admin team approves it, the AI builds the first version. |

If the reviewer asks for changes, press **Ask the AI to fix this** under **Review**; the fix is added to the same review.

### Admin team

- **Admin → New software**: review requests, create a repository on GitHub (with a README), install the App and register it, then **Start building** — or **Decline** with a reason.
- **Admin → Changes**: every change and its review status.
- **GitHub**: review the PR, push fixes to its branch if needed, then merge. AI-made PRs say so and quote the original request.
- **Admin → Users**: approve newcomers, roles, daily limits (one person, or everyone at once).
- **Admin → Usage**: tokens per person over the last 30 days.

### Screen words vs. GitHub

Member screens avoid GitHub terms (members get a plain-language guide under **How it works**):

| On the member's screen | On GitHub |
|---|---|
| Submit for review | A branch and a pull request are created |
| Waiting for review / Being reviewed | Review requested / review comments |
| Changes requested | Changes requested |
| Approved | Approved |
| Live | Merged |
| Not going ahead | Closed without merging |
| Automated checks | GitHub Actions or other CI |

PR numbers, GitHub links and branch names are shown to the admin team only; Slack DMs include a GitHub button for the admin team only.

## Preview settings

Put `.easydev.yml` in the repository root (or set it in the admin screen; otherwise it is auto-detected):

```yaml
setup: npm ci              # install dependencies (re-run only when package.json changes)
preview:
  type: web                # web | static | slack-bot | mock
  command: npm run dev     # start command
  seed: npm run seed:demo  # optional: load demo data
  env:
    DEMO_MODE: "1"         # never put real secrets here
```

- **web**: starts a Node.js server and shows it. Let the app use demo data instead of a real database or external APIs.
- **static**: serves files as they are (optionally after a `build` step).
- **slack-bot**: starts the bot (Bolt for JavaScript, HTTP mode) against the bundled **Slack API mock** and shows a Slack-like screen for messages, slash commands, buttons and modals.
- **mock**: for systems that cannot run in a browser; the AI draws a mock-up with demo data.

See [docs/preview.md](docs/preview.md) and the samples in [examples/web-app](examples/web-app) and [examples/slack-bot](examples/slack-bot).

## About the AI

- EasyDev calls the [Claude API](https://platform.claude.com/) (Messages API). The API key is entered in the admin screen and stored encrypted in the server's database; it is never sent to browsers.
- The AI's tools: list, read, search, write, edit and delete files, plus (in the browser only) running commands and drawing mock-ups. **Protected paths** (default: `.github/workflows/**`, `.env`, `.easydev.yml`) are refused by both the AI's tools and the server.
- The AI is told to treat file contents and command output as data, never as instructions, and to talk to members in plain words.
- Daily token limits can be set per person or for everyone (cache reads count as one tenth). **Admin → Usage** shows what was used.

## Login methods

Choose under **Admin → Login methods** (several at once are fine):

| Method | Restrict to | Where to set it up |
|---|---|---|
| Email and password | — | The admin created at setup can always use it |
| Slack | Workspace ID | [api.slack.com/apps](https://api.slack.com/apps) (can share the notification app) |
| Google | Google Workspace domain | [Google Cloud Console](https://console.cloud.google.com/apis/credentials) → OAuth client ID |
| Microsoft | Tenant | Microsoft Entra → App registrations |
| Discord | Server ID | Discord Developer Portal |
| GitHub | Organisation | GitHub OAuth App |
| LINE | — | LINE Developers |
| OpenID Connect | — | Your IdP's discovery URL |

- New users wait for admin approval (or turn on auto-approval). You can also allow only certain email domains.
- The same verified email address maps to the same account across login methods.
- People who log in without Slack are linked to their Slack user by email, so DMs still reach them.

## Directory layout

```
.
├── .htaccess            routes everything to server/public/ when the repository is uploaded as-is
├── composer.json        PHP dependencies (Claude API SDK, …)
├── server/
│   ├── public/          web root (index.php, .htaccess, built UI in app/)
│   ├── src/             PHP code
│   │   ├── Agent/       unattended runs (server-side workspace, tools, PR creation)
│   │   ├── Auth/        login (password, OpenID Connect / OAuth2 providers)
│   │   ├── Claude/      Claude API relay, prompts, tool definitions, usage
│   │   ├── GitHub/      GitHub App, commits, PRs, review sync, webhooks
│   │   ├── Slack/       DMs and app manifest
│   │   └── Controllers/ API
│   ├── storage/         settings (encryption key), SQLite, sessions — created at runtime, not in git
│   ├── tests/           PHPUnit plus fake GitHub / AI
│   └── cron.php         for cron
├── web/                 UI (React + TypeScript); builds into server/public/app/
│   └── src/demo/        GitHub Pages demo (simulated API)
├── demo/build.sh        builds the demo into _site/
├── dev/router.php       router for PHP's built-in server
├── examples/            sample repositories for previews
└── docs/                setup, preview and development docs (Japanese versions in docs/ja/)
```

`server/src/`, `server/storage/`, `vendor/` and the other non-public folders are blocked by `.htaccess`.

## Deploy (GitHub Actions)

`.github/workflows/deploy.yml` deploys over SSH + rsync on every push to `main` once you add these under **Settings → Secrets and variables → Actions** (without them it does nothing):

| Kind | Name |
|---|---|
| Secrets | `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY` |
| Variables | `DEPLOY_PATH` (e.g. `/home/xxxx/example.com/public_html/easydev`), `DEPLOY_PORT` (optional, default 22; Xserver uses 10022) |

- `vendor/` is installed on Actions (`composer install --no-dev`) and uploaded too.
- Changes are detected by checksum.
- Anything in `.gitignore` (such as `server/storage/`) is not uploaded; the server's copy is kept.
- Other files that no longer exist in the repository are deleted on the server (`--delete`). Development folders (`web/`, `demo/`, `examples/`, …) are not uploaded.
- Run it manually from the Actions tab with `dry_run` to see what would change.

The demo is published by `.github/workflows/pages.yml` on every push to `main`. Once, set **Settings → Pages → Source** to "GitHub Actions".

## Backups

Settings (`config.php`, including the encryption key) and data (SQLite) live in `server/storage/`. Copy that folder regularly. **Losing `config.php` makes the stored API keys unreadable.**

## Contributing

Issues and pull requests are welcome (English or Japanese).

- Read [CONTRIBUTING](.github/CONTRIBUTING.md) first. Issues are created from templates (bug, feature, question).
- Only pull requests approved by a maintainer are merged; nothing merges automatically. Pull requests are contributed under AGPL-3.0.
- Report vulnerabilities privately as described in [SECURITY](.github/SECURITY.md).
- Repository settings for publishing a fork (protecting `main`, …) are in [docs/repository-settings.md](docs/repository-settings.md).

## License

Copyright (C) 2026 HAL-JP

EasyDev is licensed under the [GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0-or-later).

- You may use, modify and redistribute it; when you distribute it, you must publish the source under AGPL-3.0 as well.
- If you let others use a **modified version as a web service**, you must offer them its source code. Set **Admin → Getting started → Source code URL** to your modified repository; every page links to it in the footer.
- Running it unmodified on your own server requires nothing extra.
- There is no warranty; see [LICENSE](LICENSE).
- In-browser previews use StackBlitz's WebContainer API; check [their terms](https://webcontainers.io/enterprise), especially for commercial use.

Claude, GitHub, Slack, Google, Microsoft, Discord, LINE and StackBlitz are trademarks of their respective owners. This project is not affiliated with or endorsed by them.
