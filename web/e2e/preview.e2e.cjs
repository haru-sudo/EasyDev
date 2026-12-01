/*
 * Live preview test: boots a real WebContainer in Chromium and runs examples/web-app
 * (or examples/slack-bot with E2E_EXAMPLE=slack-bot) through the preview panel.
 * Needs network access to StackBlitz's WebContainer hosts and npm.
 */
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const ROOT = path.resolve(__dirname, '..', '..');
const PORT = Number(process.env.E2E_PORT || 8198);
const BASE = `http://127.0.0.1:${PORT}`;
const EXAMPLE = process.env.E2E_EXAMPLE || 'web-app';
const storage = fs.mkdtempSync(path.join(os.tmpdir(), 'easydev-pv-'));
const shots = process.env.SCREENSHOTS;

(async () => {
  const server = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', path.join(ROOT, 'server/public'), path.join(ROOT, 'server/tests/e2e/router.php')], {
    env: { ...process.env, EASYDEV_STORAGE: storage, E2E_REPO_DIR: path.join(ROOT, 'examples', EXAMPLE) },
    stdio: 'ignore',
  });
  await new Promise((r) => setTimeout(r, 800));
  const proxy = process.env.HTTPS_PROXY || process.env.https_proxy;
  const browser = await chromium.launch(proxy ? { proxy: { server: proxy, bypass: '127.0.0.1,localhost' } } : {});
  const page = await browser.newPage({ viewport: { width: 1360, height: 860 }, locale: 'ja-JP' });
  page.on('console', (m) => process.env.DEBUG && console.log('[console]', m.text()));
  page.on('response', (r) => process.env.DEBUG && r.status() >= 400 && console.log('[http]', r.status(), r.url()));
  page.on('requestfailed', (r) => process.env.DEBUG && console.log('[failed]', r.url(), r.failure()?.errorText));
  try {
    await page.goto(BASE + '/');
    const csrf = await page.evaluate(async () => (await (await fetch('/api/bootstrap')).json()).csrf);
    const call = (method, url, body) => page.evaluate(async ([m, u, b, c]) => (await fetch(u, { method: m, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': c }, body: b ? JSON.stringify(b) : undefined })).json(), [method, url, body, csrf]);
    await call('POST', '/api/install', { adminName: 'Admin', adminEmail: 'a@example.com', adminPassword: 'password1234', locale: 'ja', db: { driver: 'sqlite' } });
    const csrf2 = await page.evaluate(async () => (await (await fetch('/api/bootstrap')).json()).csrf);
    await page.evaluate(async ([c]) => fetch('/api/admin/repositories', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': c }, body: JSON.stringify({ installationId: 1, owner: 'org', name: 'site' }) }), [csrf2]);
    const task = await page.evaluate(async ([c]) => (await fetch('/api/tasks', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': c }, body: JSON.stringify({ repositoryId: 1, request: 'プレビューを確認したい' }) })).json(), [csrf2]);
    console.log('crossOriginIsolated:', await page.evaluate(() => crossOriginIsolated));
    await page.goto(`${BASE}/tasks/${task.id}`);
    await page.click('button:has-text("プレビュー") >> nth=1');
    await page.getByRole('button', { name: /プレビューを起動/ }).waitFor({ timeout: 120000 });
    await page.getByRole('button', { name: /プレビューを起動/ }).click();
    if (EXAMPLE === 'slack-bot') {
      await page.getByText('Demo Workspace').waitFor({ timeout: 300000 });
      await page.fill('input[placeholder^="#general"]', 'hello');
      await page.keyboard.press('Enter');
      await page.getByText('Hello, ').waitFor({ timeout: 30000 });
      await page.fill('input[placeholder^="#general"]', '/duty');
      await page.keyboard.press('Enter');
      await page.getByText("This week's duty").waitFor({ timeout: 30000 });
      await page.click('button:has-text("Got it!")');
      await page.getByText('Thanks, ').waitFor({ timeout: 30000 });
    } else {
      const frame = page.frameLocator('iframe[title=preview]');
      await frame.getByText('Alex Morgan').waitFor({ timeout: 180000 });
    }
    if (shots) await page.screenshot({ path: path.join(shots, `preview-${EXAMPLE}.png`) });
    console.log('PREVIEW PASSED');
  } catch (e) {
    console.error('PREVIEW FAILED:', e.message);
    if (shots) await page.screenshot({ path: path.join(shots, `preview-${EXAMPLE}-failure.png`) });
    process.exitCode = 1;
  } finally {
    await browser.close();
    server.kill();
    fs.rmSync(storage, { recursive: true, force: true });
  }
})();
