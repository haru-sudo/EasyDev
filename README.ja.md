<div align="center">

# EasyDev

**小さな団体・チームのための「チャットで頼めるシステム改修」ツール**
修正依頼・AI と一緒に改修・新しいソフトの作成依頼・審査（プルリクエスト）状況の確認

[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-003B57?logo=sqlite&logoColor=white)](https://www.sqlite.org/)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)](https://react.dev/)
[![Claude](https://img.shields.io/badge/Claude_API-D97757?logo=anthropic&logoColor=white)](https://platform.claude.com/)
[![License: AGPL-3.0](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](LICENSE)

**[デモを見る](https://haru-sudo.github.io/EasyDev/)**（架空のサンプルデータ。ブラウザの中だけで動きます）

[English](README.md)

</div>

---

## 概要

みんなで使っているシステム（Web サイト、Slack ボットなど）を、**プログラミングができないメンバーでも直せる**ようにするための Web サービスです。

メンバーは「お知らせをもっと目立たせてほしい」のように**普通の言葉で頼むだけ**。AI（Claude）が GitHub のリポジトリを読んで修正案を作り、**プルリクエスト（PR）** にします。反映（マージ）するかどうかは、これまでどおり **管理者(システム課)** が GitHub で決めます。メンバーに GitHub のアカウントは要りません。

PHP と SQLite で動くので、**PHP が動くレンタルサーバーに置くだけ**で使えます。Docker もサーバーでのコマンド実行も要りません。

## 主な機能

| 機能 | 内容 | 既定 |
|---|---|:-:|
| **修正依頼（おまかせ）** | メンバーは依頼を書くだけ。AI がサーバー側で自動で修正案を作って PR を出し、管理者(システム課)が確認・修正してマージする | ON |
| **AI と一緒に改修** | メンバーが AI とチャットしながら直す。AI は先に計画を説明し、OK をもらってから編集。差分表示・「1つ前に戻す」付き | ON |
| **新しいソフトの作成依頼** | 「こんなソフトがほしい」をフォームで依頼。AI が仕様案をまとめ、管理者(システム課)が承認してリポジトリを用意すると、AI が最初の版を作って PR にする | ON |
| **ブラウザ内プレビュー** | 変更したシステムをメンバーのブラウザの中で動かして確認。Web アプリはデモデータで起動、Slack ボットは本物そっくりの Slack 画面で試せる。動かせないシステムは AI が「仮プレビュー」を作る | ON |
| **状況の確認** | 確認待ち・修正依頼あり・承認済み・反映済みと自動チェックの結果を、専門用語を使わずに表示。指摘は「AI にこの指摘を直してもらう」で直せる | 常に有効 |
| **はじめての人向けの使い方** | 画面の「使い方」で、流れ・頼み方・状況の意味・ことばの意味をやさしく説明 | 常に有効 |
| **Slack の DM 通知** | 審査に出した・修正依頼・承認・反映・自動チェックの失敗などを Slack アプリが DM で知らせる。管理者(システム課)には新しい依頼を知らせる | Slack 設定時 |
| **ログイン** | Slack・Google・Microsoft・Discord・GitHub・LINE・OpenID Connect・パスワードから管理者(システム課)が選ぶ。ワークスペースやドメインで制限でき、新しい人は承認制 | パスワード |
| **管理** | 対象リポジトリ、AI が触れないパス、AI への指示、プレビュー設定、1日の利用上限、利用量の確認 | 常に有効 |
| **日本語 / English** | 画面・通知・AI の返答がユーザーの言語に合わせて切り替わる | 常に有効 |

## デモ

https://haru-sudo.github.io/EasyDev/ で、架空のチームの Web サイトを使って画面を試せます。

- サーバーは使わず、ブラウザの中で API をまねて動かしています（`web/src/demo/`）。変更はそのブラウザにだけ保存され、画面上部の「最初の状態に戻す」で元に戻せます。
- AI の返答は見本です（実際の Claude は呼びません）。GitHub・Slack には何も送りません。
- 審査に出した変更は、数秒後に自動で「承認」→「反映」されます（本物では管理者(システム課)が GitHub で行います）。
- GitHub Pages ではブラウザ内プレビューの仕組み（WebContainer）が動かないため、プレビューは「仮プレビュー」だけです。

## しくみ

```mermaid
graph LR
    M["メンバー<br/>ブラウザ"]
    A["管理者(システム課)<br/>ブラウザ・GitHub"]
    APP["EasyDev<br/>PHP + SQLite"]
    WC["WebContainer<br/>ブラウザ内の実行環境"]
    CLAUDE["Claude API"]
    GH["GitHub<br/>（GitHub App）"]
    SLACK["Slack<br/>DM 通知"]
    IDP["ログイン<br/>Slack / Google など"]

    M --> APP
    M --- WC
    A --> APP
    A -->|"レビュー・マージ"| GH
    APP -->|"AI の呼び出し（APIキーはサーバーだけ）"| CLAUDE
    APP -->|"取得・コミット・PR 作成"| GH
    GH -->|"Webhook（審査状況）"| APP
    APP --> SLACK
    APP -->|"OpenID Connect / OAuth"| IDP
```

- **AI と一緒に改修**するときは、リポジトリのファイル・AI のツール（読む・探す・書く・コマンド実行）・プレビューが**メンバーのブラウザの中**（[WebContainer](https://webcontainers.io/)）で動きます。サーバーは Claude API の中継と GitHub の操作だけをします。
- **おまかせの修正依頼**と**新しいソフトの作成依頼**では、AI が**サーバー側**でファイルを読み書きして修正案を作ります（コマンドは実行しません）。1 回の AI 呼び出しごとに区切って進めるので、レンタルサーバーの実行時間の制限に引っかかりません。依頼のページを開いている間・cron・（対応サーバーでは）応答を返したあとの処理で進みます。
- PR の作成者は EasyDev の Bot（GitHub App）なので、管理者(システム課)は自分のアカウントで Approve できます。**EasyDev がマージすることはありません。**

## 動作環境

- PHP 8.2 以上（`curl`・`openssl`・`sodium`・`mbstring`・`pdo_sqlite` または `pdo_mysql`）
- Apache または LiteSpeed（`.htaccess` の `mod_rewrite`・`mod_headers`）と HTTPS
- Composer の依存（`vendor/`）。サーバーで `composer install` するか、[デプロイ](#デプロイgithub-actions)で入れます
- [Claude](https://platform.claude.com/settings/keys) の API キー（従量課金。料金は設置者のアカウントに請求）
- GitHub（対象リポジトリの管理者権限を持つアカウントが 1 つ）
- ブラウザ内プレビューを使うメンバーは、パソコン版の Chrome / Edge。ほかのブラウザやスマホでも、依頼・チャット・仮プレビュー・審査状況の確認はできます

## はじめかた

### 手元で試す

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

http://localhost:8000/ を開くと、最初に **セットアップ画面**（管理者(システム課)のアカウントとデータベース）が出ます。

### サーバーに置く

1. リポジトリの中身を、Web から見えるディレクトリ（例: `public_html/easydev/`）に置きます。
   - ドメイン（サブドメイン）の公開フォルダーを `server/public` に向けられる場合は、そうするのがおすすめです。
   - 向けられない場合も、リポジトリ直下の `.htaccess` が `server/public/` 以外（コード・設定・データ）へのアクセスを禁止します。
2. 同じ場所で `composer install --no-dev` を実行します（[デプロイ](#デプロイgithub-actions)を使う場合は不要）。
3. `server/storage/` に PHP から書き込めるようにします（設定ファイル・SQLite・セッションが入ります）。
4. ブラウザで開き、**すぐに** セットアップ画面で管理者(システム課)のアカウントを作ります（セットアップが終わるまでは、最初にアクセスした人が作れるため）。
5. （おすすめ）cron を設定します。おまかせの修正依頼を進めたり、届かなかった Webhook の分を取り直したりします。

   ```bash
   */5 * * * * php /home/あなたのアカウント/example.com/public_html/easydev/server/cron.php
   ```

`main` に push したら自動でサーバーへ反映したい場合は、[デプロイ](#デプロイgithub-actions)を参照してください。

### 最初にする設定

管理者(システム課)でログインして **管理 → はじめに** を開くと、やることが順番に出ます。詳しくは [docs/ja/setup.md](docs/ja/setup.md)。

1. **AI設定**: Claude の API キーを登録して「接続テスト」。モデル（既定 Claude Opus 5.5）・考える深さ・1 人 1 日の上限を決める
2. **GitHub・リポジトリ**: 「GitHub App を作成する」（ワンクリック）→ 対象リポジトリにインストール → EasyDev に登録。リポジトリごとに、AI への指示・保護するパス・プレビュー設定を決める
3. **ログイン方法**: 使う方法を選び、表示されるリダイレクト URL をプロバイダーに登録して有効にする
4. **Slack通知**: 表示されるマニフェストで Slack アプリを作り、Bot Token を登録してテスト送信

## 使い方

### メンバー

**新しい変更** から、やりたいことに合わせて選びます。

| やりたいこと | 選ぶもの | その後 |
|---|---|---|
| 直してほしい・機能を足してほしい（自分では作らない） | 今のシステムを直す → **おまかせで依頼する** | AI が修正案を作って審査に出す。結果は画面と Slack で届く |
| 自分で AI と相談しながら直したい | 今のシステムを直す → **AI と相談しながら自分で作る** | 計画 → OK → 編集 → プレビュー → 審査に出す |
| 新しいソフトがほしい | **新しいソフトを作ってほしい** | AI が仕様案をまとめ、管理者(システム課)が承認すると AI が最初の版を作る |

審査で修正を頼まれたら、**レビュー状況** の「AI にこの指摘を直してもらう」を押すと、AI が直して同じ PR に追加します。

### 画面のことばと GitHub の対応

メンバー向けの画面では、GitHub の専門用語を使わずに表示します（メンバー向けの説明は画面の **使い方** にあります）。

| メンバーの画面 | GitHub では |
|---|---|
| 審査に出す | ブランチを作ってプルリクエスト（PR）を作成 |
| 確認待ち・確認中 | レビュー待ち・レビューコメントあり |
| 修正依頼あり | Changes requested |
| 承認済み | Approved |
| 反映済み | マージ済み |
| 見送り | マージせずにクローズ |
| 自動チェック | GitHub Actions などの CI |

PR 番号や GitHub へのリンク、ブランチ名は管理者(システム課)にだけ表示します。Slack の通知でも、GitHub のボタンは管理者(システム課)にだけ付きます。

### 管理者(システム課)

- **管理 → 新規作成依頼**: 新しいソフトの依頼を確認し、GitHub でリポジトリを作って（README 付き）App をインストール・登録し、「作成を始める」。見送る場合は理由を添えて「見送る」
- **管理 → 申請一覧**: すべての変更と審査状況
- **GitHub**: PR をレビューし、必要ならそのブランチを直接直してからマージする。AI が作った PR には「AI が自動で作った修正案」と元の依頼が書いてあります
- **管理 → ユーザー**: 新しく来た人の承認、権限、1 日の利用上限
- **管理 → 利用量**: ユーザーごとの過去 30 日のトークン数

## プレビューの設定

リポジトリの直下に `.easydev.yml` を置くと、プレビューの方法を決められます（管理画面でも設定できます。どちらも無ければ自動で判定します）。

```yaml
setup: npm ci              # 依存のインストール（package.json が変わったときだけ再実行）
preview:
  type: web                # web | static | slack-bot | mock
  command: npm run dev     # 起動コマンド
  seed: npm run seed:demo  # デモデータの投入（任意）
  env:
    DEMO_MODE: "1"         # 本物の秘密情報は書かない
```

- **web**: Node.js のサーバーを起動して表示。本物の DB や外部 API の代わりにデモデータを使えるようにしておくのがコツです
- **static**: そのまま（または `build` してから）配信
- **slack-bot**: 同梱の **Slack API モック**に向けてボット（Bolt for JavaScript・HTTP モード）を起動し、Slack そっくりの画面でメッセージ・スラッシュコマンド・ボタン・モーダルを試す
- **mock**: ブラウザで動かせないシステム用。AI がデモデータ入りの見本画面を作る

詳しくは [docs/ja/preview.md](docs/ja/preview.md)、見本は [examples/web-app](examples/web-app) と [examples/slack-bot](examples/slack-bot)。

## AI について

- 使うのは [Claude API](https://platform.claude.com/)（Messages API）です。API キーは管理画面で登録し、サーバーの DB に暗号化して保存します（画面やブラウザには返しません）。
- AI のツールはファイルの一覧・読み込み・検索・書き込み・部分編集・削除と、（ブラウザ内でだけ）コマンド実行・仮プレビューです。**保護するパス**（既定: `.github/workflows/**`・`.env`・`.easydev.yml`）は、AI もサーバーも変更を拒否します。
- AI には、ファイルやコマンドの出力に書かれた指示には従わないよう指示しています。
- 1 人 1 日の上限トークン数を決められます（キャッシュの読み込みは 1/10 で数えます）。管理 → 利用量 で使った量を確認できます。

## ログイン方法

**管理 → ログイン方法** で、使う方法を選びます（複数可）。

| 方法 | 利用者の制限 | 準備 |
|---|---|---|
| メールアドレスとパスワード | — | セットアップで作った管理者(システム課)は常に使えます |
| Slack | ワークスペース ID | [api.slack.com/apps](https://api.slack.com/apps)（通知用アプリと共用可） |
| Google | Google Workspace のドメイン | [Google Cloud Console](https://console.cloud.google.com/apis/credentials) の OAuth クライアント ID |
| Microsoft | テナント | Microsoft Entra のアプリの登録 |
| Discord | サーバー ID | Discord Developer Portal |
| GitHub | Organization | GitHub の OAuth App |
| LINE | — | LINE Developers |
| OpenID Connect | — | 各 IdP の Discovery URL |

- 新しく来た人は、管理者(システム課)が承認するまで使えません（自動承認にも切り替えられます）。許可するメールドメインでも絞り込めます。
- 確認済みの同じメールアドレスなら、別のログイン方法でも同じアカウントになります。
- Slack 以外でログインした人も、メールアドレスで Slack のユーザーと自動で紐づき、DM が届きます。

## ディレクトリ構成

```
.
├── .htaccess            リポジトリをそのまま公開フォルダーに置いたときの振り分け（server/public/ へ）
├── composer.json        PHP の依存（Claude API の SDK など）
├── server/
│   ├── public/          公開ディレクトリ（index.php・.htaccess・ビルド済みの画面 app/）
│   ├── src/             PHP のコード
│   │   ├── Agent/       おまかせ依頼の自動実行（サーバー側の作業コピー・ツール・PR 作成）
│   │   ├── Auth/        ログイン（パスワード・OpenID Connect / OAuth2 の各プロバイダー）
│   │   ├── Claude/      Claude API の中継・プロンプト・ツール定義・利用量
│   │   ├── GitHub/      GitHub App・コミット・PR・審査状況の同期・Webhook
│   │   ├── Slack/       DM 通知・アプリのマニフェスト
│   │   └── Controllers/ API
│   ├── storage/         設定ファイル（暗号鍵）・SQLite・セッション（自動で作られる。リポジトリに含めない）
│   ├── tests/           PHPUnit と、偽物の GitHub / AI
│   └── cron.php         cron 用
├── web/                 画面（React + TypeScript）。ビルドすると server/public/app/ に出力
│   └── src/demo/        GitHub Pages のデモ（ブラウザの中で API をまねる）
├── demo/build.sh        デモをビルドして _site/ に出力
├── dev/router.php       手元で動かすための PHP 組み込みサーバー用ルーター
├── examples/            プレビューを試すための見本リポジトリ
└── docs/                設定・プレビュー・開発のドキュメント
```

`server/src/`・`server/storage/`・`vendor/` などは `.htaccess` で Web から直接見えないようにしています。

## デプロイ（GitHub Actions）

`.github/workflows/deploy.yml` は、SSH + rsync でサーバーへ反映します。リポジトリの **Settings → Secrets and variables → Actions** に次を登録すると、`main` への push で動きます（登録していなければ何もしません）。

| 種類 | 名前 |
|---|---|
| Secrets | `DEPLOY_HOST`・`DEPLOY_USER`・`DEPLOY_SSH_KEY` |
| Variables | `DEPLOY_PATH`（例: `/home/xxxx/example.com/public_html/easydev`）・`DEPLOY_PORT`（任意。既定 22。Xserver は 10022） |

- Actions 上で `composer install --no-dev` した `vendor/` も一緒に送ります。
- 変更の判定はファイルの内容（チェックサム）で行います。
- `.gitignore` にあるもの（`server/storage/` の設定・DB など）は転送せず、サーバー上のものを残します。
- それ以外で GitHub に無いファイルは、サーバーから削除されます（`--delete`）。開発用の `web/`・`demo/`・`examples/` などは送りません。
- Actions タブから手動実行（`dry_run`）すると、何が変わるかだけを確認できます。

デモ（GitHub Pages）は `.github/workflows/pages.yml` が `main` への push で更新します。初回だけ **Settings → Pages** の Source を「GitHub Actions」にしてください。

## データのバックアップ

設定（暗号鍵を含む `config.php`）とデータ（SQLite）は `server/storage/` にあります。定期的にこのフォルダーをコピーしてください。**`config.php` を失うと、保存した API キーなどが読めなくなります。**

## 貢献

Issue・Pull Request を歓迎します。

- 始める前に [貢献のしかた](.github/CONTRIBUTING.md) を読んでください。Issue はテンプレート（不具合・要望・質問）から作れます。
- Pull Request は、メンテナーが承認したものだけをマージします（自動ではマージされません）。送った Pull Request は AGPL-3.0 で提供されることになります。
- 脆弱性は公開の Issue にせず、[セキュリティ](.github/SECURITY.md) の方法で非公開で知らせてください。
- フォークして公開する場合のリポジトリの設定（main の保護など）は [docs/ja/repository-settings.md](docs/ja/repository-settings.md) にまとめています。

## ライセンス

Copyright (C) 2026 HAL-JP

このソフトウェアは [GNU Affero General Public License v3.0](LICENSE)（AGPL-3.0-or-later）で公開しています。

- 利用・改変・再配布は自由ですが、配布するときは同じ AGPL-3.0 でソースコードを公開する必要があります。
- 改変したものを **Web サービスとして他人に使わせる場合も**、その利用者に改変後のソースコードを提供する必要があります。**管理 → はじめに** の「ソースコードの URL」を改変版のリポジトリに変更すると、全ページの下にリンクが表示されます。
- 自分たちのサーバーに置いて、改変せずに使うだけなら、特にやることはありません。
- 保証はありません。詳しくは [LICENSE](LICENSE) を読んでください。
- ブラウザ内プレビューは StackBlitz の WebContainer API を使っています。利用条件（特に商用利用）は [StackBlitz の案内](https://webcontainers.io/enterprise)を確認してください。

「Claude」「GitHub」「Slack」「Google」「Microsoft」「Discord」「LINE」「StackBlitz」は、それぞれの権利者の商標または登録商標です。このソフトはそれらの会社とは関係がなく、公認・提携を受けたものではありません。
