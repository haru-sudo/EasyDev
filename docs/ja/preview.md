# プレビュー設定 / Preview settings

([English](../preview.md))

EasyDev のプレビューは**メンバーのブラウザの中**（StackBlitz WebContainer）で動きます。サーバーでは何も実行しません。
Previews run **inside the member's browser** (StackBlitz WebContainer). Nothing runs on the server.

## 設定の優先順位 / Where settings come from

1. リポジトリのルートの `.easydev.yml`（`.easydev.yaml` も可） / `.easydev.yml` in the repository root
2. 管理画面のリポジトリ設定「プレビュー設定（YAML）」 / The admin's per-repository preview settings
3. 自動判定 / Auto-detection

`.easydev.yml` は既定で「保護するパス」に入っているので、AI やメンバーは変更できません。
`.easydev.yml` is a protected path by default, so the AI cannot change it.

## 書式 / Format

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

## タイプ別の説明 / Types

### web

Node.js のサーバーを起動し、開いたポートを画面内に表示します。`PORT` 環境変数（`port` を指定した場合）を読むようにしておくと確実です。

- 本物のデータベースや外部 API は使えません（秘密情報をブラウザに渡さないため）。`DEMO_MODE` などでデモデータに切り替える仕組みを用意してください。
- SQLite を使うアプリなら、`seed` でデモ用の DB ファイルを作る方法が簡単です。
- Vite / Next.js / Express などの一般的な開発サーバーはそのまま動きます。

### static

`build` を実行してから `dir` を配信します。素の HTML サイトなら `dir: .` だけで動きます。

### slack-bot

EasyDev 同梱の **Slack API モック**をポート 3999 で起動し、ボットを次の環境変数付きで起動します。

| 変数 | 値 |
|---|---|
| `SLACK_BOT_TOKEN` | `xoxb-easydev-mock` |
| `SLACK_SIGNING_SECRET` | `easydev-mock-signing-secret`（モックはこの値でリクエストに署名します） |
| `SLACK_APP_TOKEN` | 空（Socket Mode は使えません） |
| `SOCKET_MODE` | `false` |
| `PORT` | `port` の値（既定 3000） |
| `NODE_OPTIONS` | `--require ./.easydev/slack-intercept.cjs` |

`slack-intercept.cjs` は `@slack/web-api` の `WebClient` を差し替え、すべての Web API 呼び出しをモックに向けます。Bolt for JavaScript はこれで自動的にモックと話します。

**ボット側の条件 / Bot requirements**

- HTTP モードで動くこと（`socketMode: true` 固定にしない）。Socket Mode を使っている場合は、`SOCKET_MODE` などの環境変数で切り替えられるようにしてください。
- `SLACK_SIGNING_SECRET` と `PORT` を環境変数から読むこと。

**モックが対応している API / Supported Web API methods**

`auth.test` `chat.postMessage` `chat.postEphemeral` `chat.update` `chat.delete` `chat.getPermalink` `reactions.add` `reactions.remove` `users.info` `users.list` `users.lookupByEmail` `conversations.info` `conversations.list` `conversations.members` `conversations.open` `conversations.history` `conversations.replies` `views.open` `views.push` `views.update` `views.publish`。それ以外は `{ ok: true }` を返します。

**画面からできること / What members can do in the simulated Slack**

- `#general` `#random` と DM へのメッセージ（`message` と、`<@U0BOT>` を含むときは `app_mention` イベント）
- スラッシュコマンド（`/` で始めると送信。`response_url` も使えます）
- ボタン・セレクトの操作（`block_actions`）
- モーダルの入力と送信（`view_submission`）

デモ用のユーザー: あなた（`U0YOU`）、Hana Tanaka（`U0TANAKA`）、Taro Sato（`U0SATO`）。ボットは `U0BOT`。

### mock

ブラウザで動かせないシステム（Python・PHP・Ruby・DB 必須のアプリ、Bolt 以外の Slack ボットなど）向けです。
「AI に仮プレビューを作ってもらう」を押すと、AI が今の変更を反映した見本画面（デモデータ入りの HTML）を作って表示します。画面には「仮プレビュー」と明示されます。

## 自動判定 / Auto-detection

| 条件 | 判定 |
|---|---|
| `package.json` の依存に `@slack/bolt` | slack-bot（`npm start` など） |
| `package.json` に `dev` スクリプト | web（`npm run dev`、`DEMO_MODE=1`） |
| `package.json` に `start` スクリプト | web（`npm start`、`DEMO_MODE=1`） |
| `build` スクリプトと `index.html` | static（`npm run build`、`dist`） |
| ルートに `index.html` | static |
| それ以外 | mock |

`package.json` があれば `setup` は `npm ci || npm install`（lockfile がある場合）または `npm install` になります。

## 注意 / Notes

- プレビュー中にコマンドが変更したファイルは保存されません。保存されるのは AI の編集ツールでの変更だけです。
- 初回の `npm install` は数分かかることがあります。同じタスクの中では `package.json` が変わらない限り再実行しません。
- WebContainer はパソコン版の Chrome / Edge で動作します。StackBlitz の利用条件（特に商用利用）は https://webcontainers.io/enterprise を確認してください。API キーを発行された場合は「管理 → AI設定」に入力します。
