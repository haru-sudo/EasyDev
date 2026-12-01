# Development guide

## Layout

```
composer.json               PHP dependencies (vendor/ at the repository root)
.htaccess                   routes everything to server/public/ when the repository is uploaded as-is
dev/router.php              router for `php -S` (same rules as .htaccess)
demo/build.sh               builds the GitHub Pages demo into _site/
server/                     PHP 8.2+, no framework
  public/index.php          front controller (+ .htaccess with COOP/COEP headers)
  src/Kernel.php            routes, CSRF, error handling, SPA fallback
  src/App.php               lazy service container (applies new DB migrations automatically)
  src/Agent/                unattended "just request it" runs: server-side workspace + tools, AutoRunner, Submitter
  src/Controllers/AppRequestController.php  "please build new software" requests
  src/Auth/                 sessions, password login, OIDC/OAuth2 providers (Providers/Presets.php)
  src/Claude/               Messages API relay (Relay.php), prompts, tools, usage limits, PR writer
  src/GitHub/               GitHub App client, Git Data API commits, PR status sync, webhooks
  src/Slack/                Slack client, DM notifier, app-manifest generator
  src/Db/                   PDO wrapper and migrations (SQLite / MySQL)
  tests/Unit/               PHPUnit tests
  tests/Support/            fakes (HTTP, GitHub, scripted Claude) used by unit and e2e tests
  tests/e2e/router.php      front controller with fakes for browser tests
web/                        React + TypeScript + Vite + Tailwind
  src/agent/                browser-side tool loop (TaskAgent.ts) and tool implementations
  src/demo/                 in-browser fake API for the GitHub Pages demo (built with `--mode demo`)
  src/sandbox/              WebContainer helpers, tar reader, working-copy model
  src/preview/              preview config, runner, Slack mock + intercept, Block Kit renderer
  src/pages/, components/   UI
  e2e/                      Playwright scripts (flow.e2e.cjs, preview.e2e.cjs)
examples/                   sample repositories for previews
```

## Two ways the AI runs

- **chat** (build it together): the loop runs in the browser and the tools run inside the WebContainer (below).
- **auto** (just send a request, new software): `Agent/AutoRunner.php` advances the task on the server one model call at a time. The working copy is the repository extracted under `server/storage/workspaces/{task}/` plus `file_snapshots`. Tools are in `Agent/ServerTools.php` (no commands). Tasks move forward via `POST /api/tasks/{id}/advance` (while the page is open), `cron.php`, and work done after `fastcgi_finish_request()`; `auto_lease_until` prevents double runs. When the AI finishes, `Agent/Submitter.php` opens the PR.

## The agent loop (chat)

1. The browser sends `POST /api/tasks/{id}/turn` (`kind: user | tool_results | retry`).
2. The server builds the Messages API request from the append-only conversation in the database, streams the call and relays it to the browser as Server-Sent Events (`Claude/Relay.php`). The full reply is stored at the end.
3. If the reply contains `tool_use`, the browser runs the tools in the WebContainer (`agent/tools.ts`) and sends the results back with `kind: tool_results`.
4. When files change, the working copy is saved with `PUT /api/tasks/{id}/files`. On submit, the server validates this saved copy and commits it.

Request defaults: `claude-opus-5-5`, adaptive thinking, effort `medium`, `max_tokens` 64000, automatic prompt caching and server-side refusal fallbacks (`fallbacks: "default"`). Model-specific options live in `Claude/ModelOptions.php`.

## Running locally

```bash
composer install
```

```bash
EASYDEV_STORAGE=/tmp/easydev EASYDEV_DEBUG=1 php -S 127.0.0.1:8080 dev/router.php
```

When you change the UI (`web/`), rebuild `server/public/app/` with `cd web && npm run build` and commit it (CI checks that it is up to date).

For UI work, keep the PHP server running and start Vite:

```bash
cd web && npm run dev
```

`EASYDEV_STORAGE` moves settings, SQLite and sessions elsewhere. `EASYDEV_DEBUG=1` includes server error details in API responses (never use it in production).

### Without GitHub or Claude

`server/tests/e2e/router.php` is a front controller with fake GitHub and Claude. It uses `examples/web-app` as the repository.

```bash
EASYDEV_STORAGE=/tmp/easydev-e2e php -S 127.0.0.1:8199 -t server/public server/tests/e2e/router.php
```

## Tests

```bash
vendor/bin/phpunit
```

```bash
cd web && npm run typecheck && npm test
```

```bash
cd web && node e2e/flow.e2e.cjs
```

`preview.e2e.cjs` boots a real WebContainer, so it needs network access to StackBlitz and npm (`E2E_EXAMPLE=slack-bot` for the Slack bot example).

## Distribution

There are no release archives. The repository itself (including the built UI in `server/public/app/`) is what you deploy. `.github/workflows/deploy.yml` deploys over SSH + rsync, and `.github/workflows/pages.yml` publishes the demo to GitHub Pages.

## Adding a login provider

Add a definition to `server/src/Auth/Providers/Presets.php` and, if needed, provider-specific handling in `OAuthProvider::profileFromClaims()` and `enforceRestrictions()`. UI strings are under `admin.login` in `web/src/i18n/{en,ja}.ts`.
