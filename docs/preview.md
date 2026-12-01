# Preview settings

EasyDev previews run **inside the member's browser** (StackBlitz WebContainer). Nothing runs on the server. ([日本語](ja/preview.md))

## Where settings come from

1. `.easydev.yml` (or `.easydev.yaml`) in the repository root
2. The admin team's per-repository "Preview settings (YAML)"
3. Auto-detection

`.easydev.yml` is a protected path by default, so the AI cannot change it (except when it builds a brand-new app).

## Format

```yaml
# Install step. Re-run only when package.json or the lockfile changed.
setup: npm ci

preview:
  type: web               # web | static | slack-bot | mock
  command: npm run dev    # start command (web, slack-bot)
  port: 3000              # web: omit to use the first port the app opens
  seed: npm run seed:demo # optional: load demo data before starting
  build: npm run build    # static: optional build step
  dir: dist               # static: folder to serve (default ".")
  events_path: /slack/events  # slack-bot: Bolt's request URL path
  env:                    # environment variables (no real secrets!)
    DEMO_MODE: "1"
```

## Types

### web

Starts a Node.js server and shows the port it opens. Reading the `PORT` environment variable (set when `port` is given) makes this reliable.

- Real databases and external APIs are not available (secrets are never sent to the browser). Give the app a way to use demo data, for example `DEMO_MODE`.
- For apps using SQLite, a `seed` command that creates a demo database file is the easiest route.
- Common dev servers (Vite, Next.js, Express, …) work as they are.

### static

Runs `build` (if given) and serves `dir`. A plain HTML site only needs `dir: .`.

### slack-bot

Starts EasyDev's bundled **Slack API mock** on port 3999 and starts the bot with these environment variables:

| Variable | Value |
|---|---|
| `SLACK_BOT_TOKEN` | `xoxb-easydev-mock` |
| `SLACK_SIGNING_SECRET` | `easydev-mock-signing-secret` (the mock signs its requests with it) |
| `SLACK_APP_TOKEN` | empty (Socket Mode is not available) |
| `SOCKET_MODE` | `false` |
| `PORT` | the `port` value (default 3000) |
| `NODE_OPTIONS` | `--require ./.easydev/slack-intercept.cjs` |

`slack-intercept.cjs` replaces `@slack/web-api`'s `WebClient` so every Web API call goes to the mock. Bolt for JavaScript talks to the mock automatically.

**Bot requirements**

- Runs in HTTP mode (do not hard-code `socketMode: true`; if you use Socket Mode, make it switchable with an environment variable such as `SOCKET_MODE`).
- Reads `SLACK_SIGNING_SECRET` and `PORT` from the environment.

**Supported Web API methods**

`auth.test` `chat.postMessage` `chat.postEphemeral` `chat.update` `chat.delete` `chat.getPermalink` `reactions.add` `reactions.remove` `users.info` `users.list` `users.lookupByEmail` `conversations.info` `conversations.list` `conversations.members` `conversations.open` `conversations.history` `conversations.replies` `views.open` `views.push` `views.update` `views.publish`. Anything else returns `{ ok: true }`.

**What members can do in the simulated Slack**

- Post to `#general`, `#random` and a DM (`message` events, plus `app_mention` when the text contains `<@U0BOT>`)
- Slash commands (start the message with `/`; `response_url` works)
- Buttons and selects (`block_actions`)
- Modal input and submission (`view_submission`)

Demo users: you (`U0YOU`), Hana Tanaka (`U0TANAKA`), Taro Sato (`U0SATO`). The bot is `U0BOT`.

### mock

For systems that cannot run in a browser (Python, PHP, Ruby, apps that need a database, Slack bots not built with Bolt, …). "Ask the AI for a mock-up" makes the AI draw a sample screen (HTML with demo data) reflecting the current change. It is clearly labelled as a mock-up.

## Auto-detection

| Condition | Result |
|---|---|
| `@slack/bolt` in `package.json` dependencies | slack-bot (`npm start`, …) |
| `dev` script in `package.json` | web (`npm run dev`, `DEMO_MODE=1`) |
| `start` script in `package.json` | web (`npm start`, `DEMO_MODE=1`) |
| `build` script and `index.html` | static (`npm run build`, `dist`) |
| `index.html` in the root | static |
| anything else | mock |

With a `package.json`, `setup` becomes `npm ci || npm install` (when a lockfile exists) or `npm install`.

## Notes

- Files changed by commands during a preview are not saved; only changes made with the AI's edit tools are.
- The first `npm install` can take a few minutes. Within a task it is not repeated unless `package.json` changes.
- WebContainers work in desktop Chrome / Edge. Check StackBlitz's terms (especially for commercial use) at https://webcontainers.io/enterprise. If StackBlitz gives you an API key, enter it under Admin → AI.
