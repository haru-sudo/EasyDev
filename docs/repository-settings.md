# Repository settings for publishing

Settings to apply on GitHub when you publish EasyDev (or your fork). These are done in GitHub's web UI. ([日本語](ja/repository-settings.md))

## 1. Protect `main` (ruleset)

Block direct pushes, force pushes and deletion of `main`, so every change goes through a pull request, review and CI.

1. Open **Settings → Rules → Rulesets**
2. **New ruleset → Import a ruleset**, and choose [`.github/rulesets/protect-main.json`](../.github/rulesets/protect-main.json)
3. Check the rules and **Create**

What it sets up:

| Rule | Effect |
|---|---|
| Target | The default branch (`main`) |
| Restrict deletions, block force pushes | History cannot be rewritten |
| Require linear history | No merge commits (changes are squashed) |
| Require a pull request | One approval, approval from [CODEOWNERS](../.github/CODEOWNERS), stale approvals dismissed on new pushes, all conversations resolved |
| Merge method | Squash only |
| Required status check | CI job `test` (PHPUnit, type check, unit tests, end-to-end browser run) |
| Bypass | Repository admins may bypass **only through a pull request** (so a sole maintainer can merge their own PR); direct pushes are still blocked |

> With more than one maintainer, remove "Repository admin" from the bypass list so that every PR needs someone else's approval.

## 2. General (Settings → General)

- **Features**: turn off Wikis and Projects if unused; keep Issues on.
- **Pull Requests**:
  - turn off "Allow merge commits" and "Allow rebase merging"; keep "Allow squash merging"
  - turn on "Always suggest updating pull request branches"
  - turn on "Automatically delete head branches"
- **About** (gear icon on the repository page):
  - Description: Let anyone on your team change your software by chatting — Claude prepares the pull request, your admins review it. Runs on PHP shared hosting.
  - Website: `https://<your-user>.github.io/EasyDev/` (the demo)
  - Topics: `claude` `ai` `github-app` `pull-requests` `no-code` `php` `react` `slack` `webcontainer` `self-hosted`

## 3. Security (Settings → Code security)

- **Private vulnerability reporting**: enable (it is the reporting channel in [SECURITY.md](../.github/SECURITY.md))
- **Dependabot alerts / Dependabot security updates**: enable (version updates are proposed weekly per [`.github/dependabot.yml`](../.github/dependabot.yml))
- **Secret scanning / Push protection**: enable (stops API keys from being committed by mistake)
- **Code scanning**: optional (CodeQL default setup for JavaScript/TypeScript)

## 4. Actions (Settings → Actions → General)

- **Workflow permissions**: "Read repository contents and packages permissions" (read-only). Each workflow declares the extra permissions it needs.
- Turn off "Allow GitHub Actions to create and approve pull requests".
- **Fork pull request workflows**: keep "Require approval for first-time contributors" (the default).

## 5. Pages (Settings → Pages)

- **Source**: GitHub Actions ([`.github/workflows/pages.yml`](../.github/workflows/pages.yml) publishes the demo)

## 6. Deploying to your own server

Add the Secrets / Variables listed under "Deploy" in the README at **Settings → Secrets and variables → Actions**. Without them, the deploy workflow does nothing.
