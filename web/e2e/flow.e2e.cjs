/*
 * End-to-end test of the main member flow against the PHP server with fake GitHub/Claude:
 * install → register repo → new task → chat → edit → submit → review approved → merged.
 *
 *   node e2e/flow.e2e.cjs            (needs php and Playwright's Chromium)
 *   SCREENSHOTS=/tmp/shots node e2e/flow.e2e.cjs
 */
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');

const ROOT = path.resolve(__dirname, '..', '..');
const PORT = Number(process.env.E2E_PORT || 8199);
const BASE = `http://127.0.0.1:${PORT}`;
const storage = fs.mkdtempSync(path.join(os.tmpdir(), 'easydev-e2e-'));
const shots = process.env.SCREENSHOTS;
const WEBHOOK_SECRET = 'e2e-webhook-secret';

function assert(cond, msg) {
  if (!cond) throw new Error('Assertion failed: ' + msg);
  console.log('  ✓ ' + msg);
}

async function shot(page, name) {
  if (shots) {
    fs.mkdirSync(shots, { recursive: true });
    await page.screenshot({ path: path.join(shots, name + '.png') });
  }
}

function fakeState() {
  return JSON.parse(fs.readFileSync(path.join(storage, 'fake-github.json'), 'utf8'));
}

async function webhook(event, payload) {
  const body = JSON.stringify(payload);
  const sig = 'sha256=' + crypto.createHmac('sha256', WEBHOOK_SECRET).update(body).digest('hex');
  const r = await fetch(BASE + '/api/github/webhook', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-GitHub-Event': event, 'X-Hub-Signature-256': sig }, body });
  return r.json();
}

(async () => {
  const server = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', path.join(ROOT, 'server/public'), path.join(ROOT, 'server/tests/e2e/router.php')], {
    env: { ...process.env, EASYDEV_STORAGE: storage, EASYDEV_DEBUG: '1', E2E_REPO_DIR: path.join(ROOT, 'examples/web-app') },
    stdio: ['ignore', 'ignore', 'pipe'],
  });
  let serverLog = '';
  server.stderr.on('data', (d) => (serverLog += d));
  await new Promise((r) => setTimeout(r, 800));
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1360, height: 860 }, locale: 'ja-JP' });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  try {
    console.log('install');
    await page.goto(BASE + '/');
    await page.getByText('EasyDevのセットアップ').waitFor();
    await shot(page, '01-install');
    const inputs = page.locator('form input:not([type=radio])');
    await inputs.nth(1).fill('代表');
    await inputs.nth(2).fill('admin@example.com');
    await inputs.nth(3).fill('password1234');
    await page.click('button:has-text("セットアップする")');
    await page.getByText('自分の変更').first().waitFor();
    assert(fs.existsSync(path.join(storage, 'config.php')), 'config written to storage');

    console.log('admin: register repository + webhook secret');
    const csrf = await page.evaluate(async () => (await (await fetch('/api/bootstrap')).json()).csrf);
    await page.evaluate(async ([csrf, secret]) => {
      await fetch('/api/admin/settings', { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ github_webhook_secret: secret, anthropic_api_key: 'sk-ant-e2e' }) });
    }, [csrf, WEBHOOK_SECRET]);
    await page.goto(BASE + '/admin/users');
    await page.locator('main input[type=number]').first().fill('1500000');
    page.once('dialog', (d) => d.accept());
    await page.click('button:has-text("全員に適用")');
    await page.getByText('全員の上限を変更しました').waitFor();
    const lim = await page.evaluate(async () => (await (await fetch('/api/admin/users')).json()));
    assert(lim.defaultLimit === 1500000 && lim.users.every((u) => u.limit === 1500000), 'daily limit applied to everyone');
    await page.goto(BASE + '/admin/github');
    await page.click('button:has-text("登録する")');
    await page.getByText('登録済み').first().waitFor();
    await shot(page, '02-admin-github');

    console.log('member flow: new task');
    await page.goto(BASE + '/tasks/new');
    await page.getByText('org/site').waitFor();
    await page.fill('textarea', 'トップページのお知らせに「説明会は毎週金曜日」と書き足したい');
    await page.click('button:has-text("AIとチャットして自分で作る")');
    await shot(page, '03-new-task');
    await page.click('button:has-text("AIに相談する")');
    await page.getByText('よければ「OK」と送ってください').waitFor({ timeout: 15000 });
    await shot(page, '04-plan');
    await page.click('button:has-text("OK、進めてください")');
    await page.getByText('変更しました！').waitFor({ timeout: 20000 });
    await page.getByText('public/index.html').first().waitFor();
    const diff = await page.locator('pre').allInnerTexts();
    assert(diff.join('\n').includes('+ ') && diff.join('\n').includes('Info session every Friday'), 'diff shows the edit');
    await shot(page, '05-changes');

    const taskUrl = page.url();
    const taskId = Number(taskUrl.split('/').pop());
    await page.reload();
    await page.getByText('変更しました！').waitFor();
    await page.getByText('public/index.html').first().waitFor({ timeout: 15000 });
    assert(true, 'conversation and edits survive a reload');

    console.log('submit');
    await page.click('header ~ div button:has-text("審査に出す"), button:has-text("審査に出す") >> nth=0');
    await page.getByRole('dialog').getByText('public/index.html').waitFor();
    await shot(page, '06-submit');
    await page.getByRole('dialog').locator('button:has-text("審査に出す")').click();
    await page.getByText('審査に出しました！').waitFor({ timeout: 15000 });
    let s = fakeState();
    assert(s.prs['1'] && s.prs['1'].title === 'お知らせの文言を更新', 'pull request opened with AI-written title');
    assert(s.prs['1'].body.includes('依頼者') && s.prs['1'].body.includes('代表'), 'PR body names the requester');
    assert(s.commits[0].files['public/index.html'].includes('Info session every Friday'), 'commit contains the edited file');
    assert(s.commits[0].message.includes('Requested-by: 代表'), 'commit has Requested-by trailer');
    await page.getByText('確認待ち').first().waitFor();
    await shot(page, '07-waiting');

    console.log('review approved via webhook');
    s.reviews.push({ id: 11, pr: 1, user: { login: 'leader' }, state: 'APPROVED', body: 'いいですね！', submitted_at: new Date().toISOString(), html_url: 'https://github.com/org/site/pull/1#r11' });
    fs.writeFileSync(path.join(storage, 'fake-github.json'), JSON.stringify(s));
    const wh = await webhook('pull_request_review', { action: 'submitted', repository: { owner: { login: 'org' }, name: 'site' }, pull_request: { number: 1 } });
    assert(wh.synced === 1, 'webhook matched the task');
    const bad = await fetch(BASE + '/api/github/webhook', { method: 'POST', headers: { 'X-GitHub-Event': 'ping', 'X-Hub-Signature-256': 'sha256=00' }, body: '{}' });
    assert(bad.status === 401, 'unsigned webhook rejected');
    await page.reload();
    await page.getByText('いいですね！').waitFor();
    assert((await page.getByText('承認済み').count()) > 0, 'status shows approved');
    await shot(page, '08-approved');

    console.log('merged');
    s = fakeState();
    s.prs['1'].state = 'closed';
    s.prs['1'].merged = true;
    fs.writeFileSync(path.join(storage, 'fake-github.json'), JSON.stringify(s));
    await webhook('pull_request', { action: 'closed', repository: { owner: { login: 'org' }, name: 'site' }, pull_request: { number: 1 } });
    await page.goto(BASE + '/');
    await page.getByText('反映済み').first().waitFor();
    await shot(page, '09-list');
    await page.goto(BASE + `/tasks/${taskId}`);
    await page.getByText('反映済み').first().waitFor();
    assert(!(await page.locator('textarea').isEnabled()), 'chat is read-only after merge');

    console.log('just request it (automatic proposal)');
    await page.goto(BASE + '/tasks/new');
    await page.getByText('org/site').first().waitFor();
    await page.fill('textarea', 'お知らせをもっと目立たせてほしい');
    await page.getByRole('button', { name: '依頼する →', exact: true }).click();
    await page.getByText('AIの修正案ができ、審査に出しました').waitFor({ timeout: 60000 });
    s = fakeState();
    assert(s.prs['2'] && s.prs['2'].body.includes('AIが自動で作った修正案'), 'automatic run opened a PR marked as an AI proposal');
    assert(s.commits.some((c) => (c.files['public/index.html'] || '').includes('📢 News')), 'automatic run edited the file');
    await page.getByText('public/index.html').first().waitFor();
    await shot(page, '10-auto-done');

    console.log('new software request');
    await page.goto(BASE + '/tasks/new');
    await page.click('button:has-text("新しいソフトを作ってほしい")');
    await page.fill('input[placeholder^="例：当番表"]', '当番表');
    await page.fill('textarea[placeholder^="例：毎週の掃除当番"]', '誰が当番か分からなくなる');
    await shot(page, '11-app-request');
    await page.click('button:has-text("依頼を送る")');
    await page.getByText('依頼を送りました').waitFor();
    await page.getByText('当番を一覧で見られるようにする').waitFor();
    await page.goto(BASE + '/admin/requests');
    await page.getByText('当番表').first().waitFor();
    await page.locator('main select').first().selectOption({ label: 'org/site' });
    await shot(page, '12-admin-request');
    await page.click('button:has-text("作成を始める")');
    await page.waitForURL(/\/tasks\/\d+$/, { timeout: 30000 });
    await page.getByText('AIの修正案ができ、審査に出しました').waitFor({ timeout: 60000 });
    s = fakeState();
    const last = s.commits[s.commits.length - 1];
    assert(last.files['.easydev.yml'] && last.files['index.html'].includes('当番表'), 'new software built with its own preview config');
    await shot(page, '13-new-app-built');

    assert(errors.length === 0, 'no uncaught page errors' + (errors.length ? ': ' + errors.join('; ') : ''));
    console.log('\nE2E PASSED');
  } catch (e) {
    console.error('\nE2E FAILED:', e.message);
    await shot(page, 'failure');
    console.error(serverLog.split('\n').filter((l) => /error|warning|easydev/i.test(l)).slice(-20).join('\n'));
    process.exitCode = 1;
  } finally {
    await browser.close();
    server.kill();
    fs.rmSync(storage, { recursive: true, force: true });
  }
})();
