# Contributing

Issues and pull requests are welcome — in English or Japanese.

## Before you start

- **Never post secrets or personal data.** Keep API keys, tokens, email addresses, names and other real data out of issues, pull requests, screenshots and sample files.
- Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).
- For larger changes, please open an issue to discuss them first.

## Issues

Pick a template (bug, feature, question). Search for an existing issue first.

## Pull requests

1. Fork the repository and branch from `main` (e.g. `fix/submit-error`, `feat/line-login`).
2. Make the change and try it locally.
3. Open a pull request and fill in the template.
4. A maintainer reviews it; **only approved pull requests are merged**.

`main` does not accept direct pushes. Every change arrives through a pull request and needs approval from a maintainer ([CODEOWNERS](CODEOWNERS)) and a passing CI. Nothing is merged automatically. Contributions are licensed under AGPL-3.0-or-later.

## Running locally

```bash
composer install
```

```bash
php -S localhost:8000 dev/router.php
```

Open http://localhost:8000/ to get the setup screen. Settings and data are created in `server/storage/` and are not committed.

To try the UI without GitHub or Claude, use the front controller with fakes (it uses `examples/web-app` as the repository):

```bash
EASYDEV_STORAGE=/tmp/easydev-e2e php -S localhost:8199 -t server/public server/tests/e2e/router.php
```

## Changing the UI (web/)

The UI is React + TypeScript. Its build output is committed to `server/public/app/` so the repository runs as uploaded.

```bash
cd web && npm ci
```

```bash
cd web && npm run dev
```

Develop at http://localhost:5173 (API requests are proxied to `php -S 127.0.0.1:8080 dev/router.php`). Add every UI string to both `web/src/i18n/en.ts` and `web/src/i18n/ja.ts`. When you are done, rebuild and commit `server/public/app/` too:

```bash
cd web && npm run build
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

To check the demo (GitHub Pages):

```bash
bash demo/build.sh
```

```bash
python3 -m http.server -d _site 8001
```
