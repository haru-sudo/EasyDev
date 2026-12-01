# リポジトリの設定（公開するとき）

([English](../repository-settings.md))

GitHub で EasyDev（またはフォークしたもの）を公開するときの設定です。画面での操作が必要なものをまとめています。

## 1. main を保護する（ルールセット）

`main` への直接 push・強制 push・削除を禁止し、すべての変更を Pull Request とレビュー・CI を通してから入れるようにします。

1. **Settings → Rules → Rulesets** を開く
2. **New ruleset → Import a ruleset** を選び、[`.github/rulesets/protect-main.json`](../../.github/rulesets/protect-main.json) を読み込む
3. 内容を確認して **Create**

読み込まれるルール:

| ルール | 内容 |
|---|---|
| 対象 | 既定のブランチ（`main`） |
| 削除の禁止・強制 push の禁止 | 履歴を書き換えられないようにする |
| 直線の履歴 | マージコミットを作らない（Squash で入れる） |
| Pull Request 必須 | 承認 1 件以上、[CODEOWNERS](../../.github/CODEOWNERS) の承認必須、新しい push で古い承認は無効、コメントはすべて解決 |
| マージ方法 | Squash のみ |
| 必須のチェック | CI の `test`（PHPUnit・型チェック・単体テスト・ブラウザでの通し確認） |
| 例外 | リポジトリの管理者は **Pull Request 経由でのみ** ルールを飛ばせる（ひとりで管理していて自分の PR を承認できない場合のため。直接 push はできない） |

> 自分以外のメンテナーがいる場合は、例外（Bypass list）から Repository admin を外すと、管理者の PR も必ず誰かの承認が必要になります。

## 2. 全般（Settings → General）

- **Features**: Wikis・Projects はオフ（使わない場合）。Issues はオン
- **Pull Requests**:
  - 「Allow merge commits」「Allow rebase merging」をオフ、「Allow squash merging」だけオン
  - 「Always suggest updating pull request branches」をオン
  - 「Automatically delete head branches」をオン
- **About**（リポジトリのトップの右側の歯車）:
  - Description: チャットで頼むだけで、AI が修正案（プルリクエスト）を作るシステム改修ツール。PHP のレンタルサーバーで動きます。
  - Website: `https://<ユーザー名>.github.io/EasyDev/`（デモ）
  - Topics: `claude` `ai` `github-app` `pull-requests` `no-code` `php` `react` `slack` `webcontainer` `self-hosted`

## 3. セキュリティ（Settings → Code security）

- **Private vulnerability reporting**: Enable（[SECURITY.md](../../.github/SECURITY.md) の報告先になります）
- **Dependabot alerts / Dependabot security updates**: Enable（バージョン更新は [`.github/dependabot.yml`](../../.github/dependabot.yml) で週 1 回まとめて提案されます）
- **Secret scanning / Push protection**: Enable（API キーなどを誤ってコミットするのを防ぎます）
- **Code scanning**: 任意（CodeQL の Default setup で JavaScript/TypeScript を対象にできます）

## 4. Actions（Settings → Actions → General）

- **Workflow permissions**: 「Read repository contents and packages permissions」（読み取りのみ）にする。各ワークフローは必要な権限を自分で宣言しています
- 「Allow GitHub Actions to create and approve pull requests」はオフ
- **Fork pull request workflows**: 「Require approval for first-time contributors」（既定）のまま

## 5. Pages（Settings → Pages）

- **Source**: GitHub Actions（[`.github/workflows/pages.yml`](../../.github/workflows/pages.yml) がデモを公開します）

## 6. デプロイ（自分たちのサーバーに反映する場合）

**Settings → Secrets and variables → Actions** に、README の「デプロイ」にある Secrets / Variables を登録します。登録しなければ、デプロイのワークフローは何もしません。
