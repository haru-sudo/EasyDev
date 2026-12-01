# セットアップガイド（管理者(システム課)向け）

([English](../setup.md))

EasyDev をレンタルサーバーに置いてから、メンバーが使えるようになるまでの手順です。

## 0. 準備するもの

| もの | 用途 |
|---|---|
| PHP 8.2 以上が動く HTTPS のサーバー | EasyDev 本体 |
| Claude API キー | AI。料金はこのキーのアカウントに請求 |
| GitHub アカウント（対象リポジトリの管理者） | GitHub App の作成とインストール |
| Slack ワークスペースの管理権限（任意） | DM 通知と Slack ログイン |

## 1. 設置

1. リポジトリの中身をサーバーに置きます。どちらかの方法で。
   - **GitHub Actions で自動反映（おすすめ）**: README の「デプロイ」の Secrets / Variables を登録して `main` に push。`vendor/` も Actions で入れて送ります。
   - **手で置く**: `git clone` したもの（または GitHub の「Download ZIP」を展開したもの）をアップロードし、同じ場所で `composer install --no-dev` を実行します。
2. 公開フォルダー（ドキュメントルート）を `server/public` に向けられる場合はそうします。
   - 向けられない場合は、`public_html/easydev/` のようにフォルダーごと置いて `https://example.com/easydev/` で使えます。リポジトリ直下の `.htaccess` が `server/public/` 以外（コード・設定・データ）へのアクセスを禁止します。
3. `server/storage` に PHP から書き込めることを確認します（パーミッション 700 または 755）。
4. ブラウザで開き、セットアップ画面で管理者(システム課)のアカウントとデータベースを設定します。
   - SQLite（おすすめ）: そのまま。ファイルは `server/storage/easydev.sqlite` に作られます。
   - MySQL: サーバーの管理画面で作ったデータベースの情報を入力します。文字コードは utf8mb4 を使います。

> 設定ファイル `server/storage/config.php` には暗号化の鍵（`app_secret`）が入っています。**消したり変えたりすると、保存した API キーなどが読めなくなります。** バックアップを取っておいてください。

### PHP の設定について

- `max_execution_time` は AI の 1 回の応答に足りる長さ（目安 300 秒以上）がおすすめです。EasyDev は `set_time_limit(0)` を試みますが、サーバーによっては上書きできません。途中で切れた場合はメンバーの画面に「もう一度試す」が出ます。
- AI の応答をリアルタイムに表示するため、出力バッファリングや gzip を無効にする設定を `.htaccess` に入れています。LiteSpeed / nginx 系のサーバーでも通常はそのまま動きます。

## 2. Claude API（管理 → AI設定）

1. [platform.claude.com](https://platform.claude.com/) で API キーを発行します。
2. EasyDev に貼り付けて「保存」→「接続テスト」。
3. モデルと effort を選びます。

| モデル | 向いている使い方 |
|---|---|
| Claude Opus 5.5（既定） | 一番かしこい。複雑な変更向き |
| Claude Sonnet 5.5 | 速くて安い。普段使いに十分 |
| Claude Haiku 5.5 | とても安い。小さな文言修正など |

「AI が応じられない場合に別モデルで自動再試行」は ON のままがおすすめです（Opus 5.5 / Sonnet 5.5 / Fable 5.2 で有効）。

## 3. GitHub（管理 → GitHub・リポジトリ）

### おすすめ: ワンクリックで GitHub App を作る

1. Organization のリポジトリなら Organization 名を入力します（個人アカウントなら空欄）。
2. 「GitHub App を作成する」→ GitHub の確認画面で作成。
3. そのまま「Install」画面に移るので、EasyDev で使うリポジトリを選んでインストールします。
4. EasyDev の画面に戻り、リポジトリの「登録する」を押します。

作られる App の権限: Contents（読み書き）、Pull requests（読み書き）、Issues・Checks・Commit statuses・Metadata（読み取り）。
Webhook: pull_request、pull_request_review、pull_request_review_comment、issue_comment、check_suite、check_run、status。

### 既存の GitHub App を使う場合

「既存の GitHub App を手動で設定する」に App ID、秘密鍵（.pem の中身）、Webhook シークレットを入れます。Webhook URL は画面に表示されます。

### おすすめの GitHub 側の設定

- `main` などのブランチ保護で「PR 必須」「承認 1 件以上」を設定する。
- GitHub Actions でテストやビルドを動かす（EasyDev の画面に結果が表示されます）。

### リポジトリごとの設定

| 項目 | 内容 |
|---|---|
| ベースブランチ | PR の向き先（既定はリポジトリの既定ブランチ） |
| メンバー向けの説明 | 「新しい変更」画面に表示 |
| AI への指示 | 規約や注意点。AI のシステムプロンプトに入ります |
| 保護するパス | AI もサーバーも変更を拒否するパス（glob。`**` 可） |
| プレビュー設定 | [preview.md](preview.md) を参照 |
| メンバーに公開する | OFF にすると一覧から消えます |

## 4. ログイン方法（管理 → ログイン方法）

共通の手順: 「ログイン方法を追加」→ 表示されたリダイレクト URL をプロバイダーに登録 → Client ID / Secret を入力 → 「有効にする」。

### Slack

1. [api.slack.com/apps](https://api.slack.com/apps) で、5 章で作る通知用アプリをそのまま使えます（マニフェストに Sign in with Slack の設定が入っています）。
2. 「Basic Information」の Client ID / Client Secret を入力します。
3. 「SlackワークスペースID」に `T` で始まる ID を入れると、そのワークスペースの人だけがログインできます。

### Google

1. [Google Cloud Console](https://console.cloud.google.com/) →「API とサービス」→「認証情報」→「OAuth クライアント ID」（ウェブアプリケーション）。
2. 「承認済みのリダイレクト URI」に EasyDev のリダイレクト URL を登録します。
3. 組織の Google Workspace に限定する場合は、ドメイン（例: `example.com`）を入力します。

### Microsoft（Entra ID）

1. Microsoft Entra 管理センター →「アプリの登録」→ リダイレクト URI（Web）を登録。
2. 「証明書とシークレット」でクライアントシークレットを作成。
3. テナントを指定すると、その組織のアカウントだけになります（空欄なら個人アカウントも含めて誰でも）。

### Discord / GitHub / LINE / OpenID Connect

- Discord: Developer Portal → OAuth2。サーバー ID を入れると、そのサーバーのメンバーだけになります。
- GitHub: Settings → Developer settings → OAuth Apps。Organization 名を入れると、そのメンバーだけになります。
- LINE: LINE Developers で LINE ログインチャネルを作成。メールアドレスの取得には別途申請が必要です。
- OpenID Connect: Keycloak、Auth0 などの Discovery URL（`https://…/.well-known/openid-configuration`）を入力します。

### ユーザーの承認


新しくログインした人は「承認待ち」になり、管理者(システム課)に Slack で通知されます。「管理 → ユーザー」で承認してください。「管理 → はじめに」で自動承認にもできます。許可するメールドメインを全体で設定することもできます。

## 5. Slack 通知（管理 → Slack通知）


1. 画面のマニフェストをコピー。
2. [api.slack.com/apps](https://api.slack.com/apps) →「Create New App」→「From a manifest」→ ワークスペースを選んで貼り付け → 作成。
3. 「Install to Workspace」。
4. 「OAuth & Permissions」の **Bot User OAuth Token**（`xoxb-`）を EasyDev に入力して保存。
5. 「テスト送信」で自分に DM が届けば完了です。

メンバーへの通知: 審査に出した／レビュー開始／修正依頼（コメントの抜粋付き）／承認／マージ／クローズ／CI 失敗。
管理者(システム課)への通知: 新しい審査申請／新しいソフトの依頼／承認待ちのユーザー／AI の自動作成の失敗。

## 6. cron（おすすめ）

次のことを定期的に行います。

- **おまかせの修正依頼・新しいソフトの作成を進める**（依頼したページを閉じても AI の作業が進むように）
- Webhook が届かなかったときのために、開いている PR の状況を取り直す
- 終わった作業の一時ファイルを消す

```bash
*/5 * * * * php /home/あなたのアカウント/example.com/public_html/easydev/server/cron.php
```

> PHP-FPM や LiteSpeed のサーバーでは、依頼を受けた直後から裏で AI の作業を進めます。cron がなくても、依頼のページを開いている間は進みます。

## 7. 新しいソフトの作成依頼への対応

メンバーから「新しいソフトを作ってほしい」が届くと、Slack で通知され、**管理 → 新規作成依頼** に並びます（AI がまとめた仕様案付き）。

1. 「GitHubで作成画面を開く」で新しいリポジトリを作ります。**「Add a README file」にチェック**を入れてください（最初のコミットが必要です）。
2. GitHub App の設定で、そのリポジトリにも App をインストールします（「All repositories」にしてあれば不要）。
3. **GitHub・リポジトリ** で新しいリポジトリを「登録する」。
4. 新規作成依頼に戻り、リポジトリと進め方（AI が自動で作る／依頼者が AI と相談しながら作る）を選んで「作成を始める」。仕様は編集できます。
5. AI が最初の版（コード・README・デモデータ・`.easydev.yml`）を作って PR を出します。レビューしてマージしてください。

## 8. アップデート

1. GitHub Actions のデプロイを使っている場合は、`main` を更新するだけです。手で置いている場合は `git pull` して `composer install --no-dev` を実行します（`server/storage/` はそのまま残ります）。
2. 画面を開くと、必要なデータベースの更新（マイグレーション）は自動で行われます。

> 更新する前に、念のため `server/storage/`（設定ファイルと SQLite）をバックアップしてください。
