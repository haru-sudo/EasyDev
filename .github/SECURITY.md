# Security policy

## Reporting a vulnerability

If you find a vulnerability (bypassing login, seeing other people's tasks, leaking API keys or tokens, running arbitrary code on the server, …), **do not open a public issue**. Report it privately here:

https://github.com/haru-sudo/EasyDev/security/advisories/new

It helps to know:

- where (screen, API, file) and how it happens
- what an attacker could do with it
- the version (commit) you tested

Please do not send real personal data or secrets. We will confirm the issue and let you know when a fix will be published.

## Supported versions

The latest code on the `main` branch.

## Operating EasyDev safely

- Create the admin account **right after** uploading (until setup is finished, whoever opens the page first can create it).
- Check that `server/storage/` (the settings file with the encryption key, the database) is not reachable from the web, i.e. that `.htaccess` is in effect.
- Protect `main` on the target repositories (pull requests and approvals required). EasyDev never merges, but this is a second line of defence.
- Keep PHP and your server up to date.
