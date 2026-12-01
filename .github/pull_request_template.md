## What changed

<!-- One to three lines. Link related issues with "Closes #123". -->

## Why

<!-- The problem or reason. -->

## How you checked it

- [ ] CI passes (PHPUnit, type check, unit tests, end-to-end browser run)
- [ ] I ran the changed screen/feature locally (`php -S localhost:8000 dev/router.php`)
- [ ] If I changed the UI, I ran `cd web && npm run build` and committed `server/public/app/`
- [ ] If I changed the UI, it still works in the demo (`bash demo/build.sh`)
- [ ] If I changed the UI, it looks fine at phone width

## Screenshots

<!-- Before / after, if the UI changed (redact personal data). -->

## Checklist

- [ ] No API keys, tokens or personal data are included
- [ ] Nothing specific to one organisation is hard-coded (per-organisation values belong in the admin screen)
- [ ] Member-facing screens gain no developer jargon (pull request, merge, branch, …)
- [ ] UI text is added in both `web/src/i18n/en.ts` and `web/src/i18n/ja.ts`

---

I agree that this pull request is contributed under the GNU AGPL-3.0-or-later.
