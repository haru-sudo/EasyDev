/*
 * GitHub Pages demo: answers EasyDev's API inside the browser, with fictional data kept in
 * localStorage. No server, GitHub, Claude or Slack is involved. Loaded only in `vite build --mode demo`.
 */
import { gunzip, parseTar } from '../sandbox/tar';
import { toBase64 } from '../sandbox/workspace';
import i18n from '../i18n';
import { seed, tr, type DemoRequest, type DemoState, type DemoTask } from './data';

const KEY = 'easydev-demo-v1';
const enc = new TextEncoder();
const dec = new TextDecoder();
const now = () => Math.floor(Date.now() / 1000);
const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms));
/** Japanese or English text, following the language chosen in the UI. */
const L = (ja: string, en: string) => tr(i18n.language ?? 'en', ja, en);

const users = [
  { id: 1, ja: '代表', en: 'Team leader', email: 'leader@example.com', role: 'admin' },
  { id: 2, ja: 'デモユーザー', en: 'Demo user', email: 'demo@example.com', role: 'admin' },
  { id: 3, ja: '新メンバー', en: 'New member', email: 'member@example.com', role: 'member' },
].map((u) => ({ ...u, get name() { return L(u.ja, u.en); } }));
const ME = 2;

let state: DemoState = load();
function load(): DemoState {
  try {
    const s = JSON.parse(localStorage.getItem(KEY) ?? 'null');
    if (s && s.version === 2) return s;
  } catch {
    /* ignore */
  }
  return seed(i18n.language ?? navigator.language ?? 'en');
}
function save() {
  try {
    localStorage.setItem(KEY, JSON.stringify(state));
  } catch {
    /* ignore */
  }
}
export function resetDemo() {
  state = seed(i18n.language ?? 'en');
  save();
}

// ---- repository files (examples/web-app, packed by demo/build.sh) ------------
let archive: Promise<ArrayBuffer> | null = null;
let baseFiles: Map<string, string> | null = null;
const archiveUrl = new URL('demo/repo.tar.gz', document.baseURI).href;
function getArchive() {
  archive ??= fetch(archiveUrl).then((r) => r.arrayBuffer());
  return archive;
}
async function base(): Promise<Map<string, string>> {
  if (!baseFiles) {
    const entries = parseTar(await gunzip((await getArchive()).slice(0)));
    baseFiles = new Map(entries.map((e) => [e.path, dec.decode(e.data)]));
  }
  return baseFiles;
}

/** Edits the demo AI knows how to make on public/index.html. */
function applyEdit(kind: string, html: string, request: string): string {
  if (kind === '@@notice') return html.replace('<p>We are looking for new members!</p>', '<p>We are looking for new members!</p>\n    <p>Info session every Friday.</p>');
  const safe = request.replace(/[<>&]/g, '').slice(0, 80);
  return html.replace('<h2>News</h2>', `<h2>📢 News</h2>\n    <p class="demo-change">(added by the demo AI) ${safe}</p>`);
}
async function resolvedFiles(t: DemoTask) {
  const b = await base();
  return Object.entries(t.files).map(([path, v]) => {
    if (v === null) return { path, content: null, deleted: true };
    const text = v.startsWith('@@') ? applyEdit(v, b.get(path) ?? '', t.request) : v;
    return { path, content: toBase64(enc.encode(text)), deleted: false };
  });
}

// ---- view helpers ------------------------------------------------------------
function displayStatus(t: DemoTask) {
  if (!t.prNumber) return 'drafting';
  if (t.prState === 'merged') return 'merged';
  if (t.prState === 'closed') return 'closed';
  if (t.reviewState === 'changes_requested') return 'changes_requested';
  if (t.reviewState === 'approved') return 'approved';
  if (t.reviewState === 'commented') return 'in_review';
  return 'waiting_review';
}
function summary(t: DemoTask) {
  return {
    id: t.id, title: t.title, repository: 'demo-org/team-site', repositoryId: 1, state: t.state, status: displayStatus(t),
    prNumber: t.prNumber, prUrl: t.prNumber ? 'https://github.com/haru-sudo/EasyDev' : null, prState: t.prState, reviewState: t.reviewState,
    checksState: t.checksState, branch: `easydev/${t.id}-change`, mode: t.mode, kind: t.kind, autoState: t.autoState, autoError: null,
    autoSteps: t.autoSteps, createdAt: t.createdAt, updatedAt: t.updatedAt,
    userName: users.find((u) => u.id === t.userId)?.name,
  };
}
const repository = {
  id: 1, owner: 'demo-org', name: 'team-site', installationId: 1, baseBranch: 'main', get description() { return L('デモ用のWebサイト', 'Demo team website'); },
  get guidance() { return L('インデントは2スペース。メンバーの個人情報は書かない。', 'Indent with 2 spaces. Never write members\' personal data.'); }, protectedPaths: ['.github/workflows/**', '.easydev.yml', '**/.env', '.env'],
  previewConfig: null, enabled: true,
};
function user(id: number) {
  const u = users.find((x) => x.id === id)!;
  return { id: u.id, name: u.name, email: u.email, avatarUrl: null, role: u.role, status: 'active', locale: (i18n.language?.startsWith('ja') ? 'ja' : 'en'), slackLinked: true, hasPassword: false, notifyPrefs: {}, dailyTokenLimit: null, createdAt: now() - 86400 * 30, lastLoginAt: now() };
}

/** Reviews happen by themselves in the demo: approved after ~8s, merged after ~16s. */
function progress(t: DemoTask) {
  if (!t.submittedAt || t.prState !== 'open') return;
  const age = now() - t.submittedAt;
  if (age > 8 && t.reviewState !== 'approved') {
    t.reviewState = 'approved';
    t.events.push({ type: 'review_approved', actor: 'leader', body: L('（デモ）ありがとう！問題ないので承認します。', '(Demo) Thanks! Looks good, approving.'), url: null, path: null, created_at: now() });
  }
  if (age > 16) {
    t.prState = 'merged';
    t.state = 'closed';
  }
  t.updatedAt = now();
  save();
}

// ---- scripted AI -------------------------------------------------------------
type Block = Record<string, unknown>;
function nextChatTurn(t: DemoTask): { content: Block[]; stop: string } {
  const last = t.messages[t.messages.length - 1];
  const results = last?.role === 'user' ? last.content.filter((b) => b.type === 'tool_result') : [];
  const lastText = last?.role === 'user' ? last.content.filter((b) => b.type === 'text').map((b) => (b as { text: string }).text).join('') : '';
  const assistantTurns = t.messages.filter((m) => m.role === 'assistant').length;
  if (results.length) {
    const id = (results[0] as { tool_use_id: string }).tool_use_id;
    if (id.startsWith('r')) return { content: [{ type: 'tool_use', id: 'e' + Date.now(), name: 'edit_file', input: { path: 'public/index.html', old_text: '<h2>News</h2>', new_text: '<h2>📢 News</h2>' } }], stop: 'tool_use' };
    if (id.startsWith('m')) return { content: [{ type: 'text', text: L('今の変更を反映した**仮プレビュー**を右側に表示しました（デモ用の見本です）。', 'I put a **mock-up preview** with your change on the right (a demo example).') }], stop: 'end_turn' };
    return { content: [{ type: 'text', text: L('変更しました！ お知らせの見出しに目印を付け、ご依頼の内容を書き足しています。\n\n右の「変更内容」で確認して、よければ **「審査に出す」** を押してください。\n\n> これはデモです。本物の EasyDev では Claude が実際にコードを読んで変更します。', 'Done! I marked the news heading and added your request.\n\nCheck it under "Changes" on the right and, if it looks good, press **"Submit for review"**.\n\n> This is a demo. In the real EasyDev, Claude reads and changes the actual code.') }], stop: 'end_turn' };
  }
  if (/仮プレビュー|mock-up|mockup/i.test(lastText)) {
    return {
      content: [{ type: 'tool_use', id: 'm' + Date.now(), name: 'show_mock_preview', input: { title: L('トップページ', 'Top page'), html: '<!doctype html><html lang="en"><body style="font-family:sans-serif;max-width:640px;margin:2rem auto"><h1>Sample Team</h1><section style="background:#f5f5f5;padding:8px 16px;border-radius:8px"><h2>📢 News</h2><p>We are looking for new members!</p></section><h2>Members</h2><ul><li><b>Alex Morgan</b> Planning, Leader</li><li><b>Sam Lee</b> Outreach, Sub-leader</li><li><b>Jordan Patel</b> Planning</li></ul></body></html>' } }],
      stop: 'tool_use',
    };
  }
  if (assistantTurns === 0) {
    return { content: [{ type: 'text', text: L('ご依頼を確認しました。\n\n**計画**\n- `public/index.html` のお知らせ欄を変更します\n- ほかのページは変えません\n\nよければ「OK、進めてください」を押してください。', 'Got it.\n\n**Plan**\n- Change the news section in `public/index.html`\n- Leave the other pages as they are\n\nIf that sounds good, press "OK, go ahead".') }], stop: 'end_turn' };
  }
  return { content: [{ type: 'text', text: L('ファイルを確認します。', 'Let me look at the file.') }, { type: 'tool_use', id: 'r' + Date.now(), name: 'read_file', input: { path: 'public/index.html' } }], stop: 'tool_use' };
}

function sse(events: [string, unknown][], delayMs = 20): Response {
  const stream = new ReadableStream({
    async start(controller) {
      for (const [ev, data] of events) {
        controller.enqueue(enc.encode(`event: ${ev}\ndata: ${JSON.stringify(data)}\n\n`));
        await sleep(delayMs);
      }
      controller.close();
    },
  });
  return new Response(stream, { headers: { 'Content-Type': 'text/event-stream' } });
}

function streamTurn(t: DemoTask, content: Block[], stop: string): Response {
  const events: [string, unknown][] = [];
  content.forEach((b, i) => {
    if (b.type === 'text') {
      events.push(['delta', { t: 'text_start', i }]);
      for (const chunk of (b.text as string).match(/[\s\S]{1,6}/g) ?? []) events.push(['delta', { t: 'text', i, d: chunk }]);
    } else {
      events.push(['delta', { t: 'tool_start', i, id: b.id, name: b.name }]);
    }
  });
  t.messages.push({ id: Date.now(), role: 'assistant', content: content as never, createdAt: now() });
  t.updatedAt = now();
  save();
  events.push(['done', { stopReason: stop, content, usage: { usedToday: 12000, limit: 2000000 } }]);
  return sse(events);
}

/** Server-side "just request it" run, done all at once in the demo. */
function runAuto(t: DemoTask) {
  const ts = now();
  const add = (role: 'user' | 'assistant', content: Block[]) => t.messages.push({ id: Date.now() + Math.random(), role, content: content as never, createdAt: ts });
  add('user', [{ type: 'text', text: t.request }]);
  add('assistant', [{ type: 'tool_use', id: 'a1', name: 'list_files', input: { path: '.' } }]);
  add('user', [{ type: 'tool_result', tool_use_id: 'a1', content: 'public/\nserver.js\npackage.json' }]);
  if (t.kind === 'new_app') {
    add('assistant', [{ type: 'tool_use', id: 'a2', name: 'write_file', input: { path: 'index.html' } }]);
    add('user', [{ type: 'tool_result', tool_use_id: 'a2', content: 'Created index.html.' }]);
    add('assistant', [{ type: 'text', text: L('最初の版を作りました（デモ）。\n\n- `index.html`: 画面（デモデータ入り）\n- `.easydev.yml`: プレビュー設定', 'I built the first version (demo).\n\n- `index.html`: the page, with demo data\n- `.easydev.yml`: preview settings') }]);
    t.files = { 'index.html': `<!doctype html>\n<html lang="en">\n<h1>${t.title.replace(/[<>&]/g, '')}</h1>\n<p>(First version made by the demo AI)</p>\n</html>\n`, '.easydev.yml': 'preview:\n  type: static\n  dir: .\n' };
  } else {
    add('assistant', [{ type: 'tool_use', id: 'a2', name: 'read_file', input: { path: 'public/index.html' } }]);
    add('user', [{ type: 'tool_result', tool_use_id: 'a2', content: 'public/index.html (lines 1-22 of 22)' }]);
    add('assistant', [{ type: 'tool_use', id: 'a3', name: 'edit_file', input: { path: 'public/index.html' } }]);
    add('user', [{ type: 'tool_result', tool_use_id: 'a3', content: 'Edited public/index.html.' }]);
    add('assistant', [{ type: 'text', text: L('ご依頼に合わせて、お知らせ欄を変更しました（デモ）。\n\n前提: ほかのページは変えていません。管理者(システム課)の方は内容を確認して反映してください。', 'I changed the news section as requested (demo).\n\nAssumption: I left the other pages as they are. Admin team: please review and merge.') }]);
    t.files = { 'public/index.html': '@@request' };
  }
  t.autoState = 'done';
  t.autoSteps = 4;
  submit(t, 'EasyDev AI');
}

function submit(t: DemoTask, actor: string) {
  if (!t.prNumber) t.prNumber = 20 + t.id;
  t.prState = 'open';
  t.reviewState = null;
  t.checksState = 'success';
  t.state = 'submitted';
  t.submittedAt = now();
  t.events.push({ type: 'submitted', actor, body: null, url: null, path: null, created_at: now() });
  t.updatedAt = now();
  save();
}

function newTask(request: string, mode: 'chat' | 'auto', kind: 'change' | 'new_app', userId = ME, title?: string): DemoTask {
  const t: DemoTask = {
    id: state.nextId++, title: title ?? request.split('\n')[0].slice(0, 60), request, mode, kind, state: 'drafting', prNumber: null, prState: null,
    reviewState: null, checksState: null, autoState: mode === 'auto' ? 'running' : null, autoSteps: 0, submittedAt: null,
    createdAt: now(), updatedAt: now(), userId, messages: [], files: {}, events: [],
  };
  state.tasks.unshift(t);
  save();
  return t;
}

function requestView(r: DemoRequest) {
  const t = r.taskId ? state.tasks.find((x) => x.id === r.taskId) : null;
  return { ...r, userName: users.find((u) => u.id === r.userId)?.name, task: t ? summary(t) : null };
}

// ---- router ------------------------------------------------------------------
const json = (data: unknown, status = 200) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });

async function handle(method: string, path: string, body: Record<string, unknown>): Promise<Response> {
  let m: RegExpMatchArray | null;
  if (path === '/api/bootstrap') {
    return json({ installed: true, csrf: 'demo', siteName: L('EasyDev デモ', 'EasyDev demo'), defaultLocale: i18n.language?.startsWith('ja') ? 'ja' : 'en', sourceUrl: 'https://github.com/haru-sudo/EasyDev', user: user(ME), providers: [], features: { claude: true, github: true, slack: true }, loginError: null, webcontainerApiKey: null });
  }
  if (path === '/api/auth/logout' || path === '/api/me/test-notification' || path === '/api/me/slack-link') return json({ ok: true, user: user(ME) });
  if (path === '/api/me') return json({ user: user(ME) });
  if (path === '/api/repositories') return json({ repositories: [{ id: 1, owner: 'demo-org', name: 'team-site', description: repository.description, baseBranch: 'main' }] });

  if (path === '/api/tasks' && method === 'GET') return json({ tasks: state.tasks.filter((t) => t.userId === ME).map((t) => (progress(t), summary(t))) });
  if (path === '/api/tasks' && method === 'POST') {
    const t = newTask(String(body.request ?? ''), body.mode === 'auto' ? 'auto' : 'chat', 'change');
    return json({ id: t.id });
  }
  if ((m = path.match(/^\/api\/tasks\/(\d+)(\/.*)?$/))) {
    const t = state.tasks.find((x) => x.id === Number(m![1]));
    if (!t) return json({ error: { code: 'not_found', message: 'Not found' } }, 404);
    const sub = m[2] ?? '';
    if (sub === '' && method === 'GET') {
      progress(t);
      const pending = (() => {
        const last = t.messages[t.messages.length - 1];
        return last?.role === 'assistant' ? last.content.filter((b) => b.type === 'tool_use').map((b) => (b as { id: string }).id) : [];
      })();
      return json({
        task: { ...summary(t), request: t.request, baseSha: 'demo', baseBranch: 'main', userName: users.find((u) => u.id === t.userId)?.name, isOwner: t.userId === ME, canEdit: true },
        repository,
        messages: t.messages,
        pendingToolUseIds: pending,
        files: await resolvedFiles(t),
        events: t.events,
        usage: { usedToday: 12000, limit: 2000000 },
      });
    }
    if (sub === '/archive') return new Response(await getArchive(), { headers: { 'Content-Type': 'application/gzip' } });
    if (sub === '/files') {
      const files = (body.files as { path: string; content: string | null; deleted: boolean }[]) ?? [];
      t.files = Object.fromEntries(files.map((f) => [f.path, f.deleted ? null : dec.decode(Uint8Array.from(atob(f.content ?? ''), (c) => c.charCodeAt(0)))]));
      save();
      return json({ ok: true });
    }
    if (sub === '/turn') {
      if (body.kind === 'user') t.messages.push({ id: Date.now(), role: 'user', content: [{ type: 'text', text: String(body.text) }], createdAt: now() });
      if (body.kind === 'tool_results') t.messages.push({ id: Date.now(), role: 'user', content: (body.results as Block[]).map((r) => ({ type: 'tool_result', ...r })) as never, createdAt: now() });
      await sleep(400);
      const { content, stop } = nextChatTurn(t);
      return streamTurn(t, content, stop);
    }
    if (sub === '/advance') {
      if (t.autoState === 'running') {
        await sleep(1500);
        runAuto(t);
      }
      return json({ task: summary(t) });
    }
    if (sub === '/submit') {
      submit(t, user(ME).name);
      return json({ task: summary(t) });
    }
    if (sub === '/sync') return (progress(t), json({ task: summary(t) }));
    if (sub === '/media') return json({ token: 'demo', url: '' });
    if (sub === '/close') {
      t.state = 'closed';
      save();
      return json({ ok: true });
    }
    if (sub === '/auto-retry') return json({ ok: true });
  }

  if (path === '/api/app-requests' && method === 'GET') return json({ requests: state.requests.filter((r) => r.userId === ME).map(requestView) });
  if (path === '/api/app-requests' && method === 'POST') {
    const title = String(body.title ?? '');
    const r: DemoRequest = {
      id: state.nextId++, userId: ME, title, details: { purpose: String(body.purpose ?? ''), users: String(body.users ?? ''), features: String(body.features ?? ''), platform: String(body.platform ?? 'other'), notes: String(body.notes ?? '') },
      spec: L(`## 目的\n${String(body.purpose ?? '')}\n\n## 機能（最初の版）\n${String(body.features ?? '') || '- 基本的な画面'}\n\n## 作り方の提案\nNode.js の小さな Web アプリ（デモデータ付き）\n\n_（デモ: 本物では Claude が仕様案をまとめます）_`, `## Purpose\n${String(body.purpose ?? '')}\n\n## Features (first version)\n${String(body.features ?? '') || '- A basic screen'}\n\n## Suggested stack\nA small Node.js web app with demo data\n\n_(Demo: the real EasyDev has Claude draft the spec.)_`),
      suggestedRepoName: 'new-app', status: 'pending', adminNote: null, repositoryId: null, taskId: null, createdAt: now(), updatedAt: now(),
    };
    state.requests.unshift(r);
    save();
    return json({ id: r.id });
  }
  if ((m = path.match(/^\/api\/app-requests\/(\d+)$/))) {
    const r = state.requests.find((x) => x.id === Number(m![1]));
    return r ? json({ request: requestView(r) }) : json({ error: { code: 'not_found', message: 'Not found' } }, 404);
  }
  if (path === '/api/admin/app-requests') return json({ requests: state.requests.map(requestView) });
  if ((m = path.match(/^\/api\/admin\/app-requests\/(\d+)\/(start|reject)$/))) {
    const r = state.requests.find((x) => x.id === Number(m![1]))!;
    if (m[2] === 'reject') {
      r.status = 'rejected';
      r.adminNote = String(body.note ?? '');
      save();
      return json({ ok: true });
    }
    const t = newTask(`# ${r.title}\n\n${String(body.spec ?? r.spec ?? '')}`, body.mode === 'chat' ? 'chat' : 'auto', 'new_app', r.userId, r.title);
    r.status = 'building';
    r.taskId = t.id;
    r.repositoryId = 1;
    save();
    return json({ taskId: t.id });
  }

  // Admin screens: plausible read-only answers.
  if (path === '/api/admin/settings') {
    return json({
      settings: { site_name: L('EasyDev デモ', 'EasyDev demo'), claude_model: 'claude-opus-5-5', claude_effort: 'medium', claude_fallbacks: '1', default_daily_token_limit: '2000000', auto_approve_users: '0', allowed_email_domains: '', default_locale: 'ja', webcontainer_api_key: '', source_url: 'https://github.com/haru-sudo/EasyDev', anthropic_api_key_set: true, github_private_key_set: true, github_webhook_secret_set: true, github_client_secret_set: true, slack_bot_token_set: true, slack_signing_secret_set: false, github_app_slug: 'easydev-demo', github_bot_login: 'easydev-demo[bot]', github_app_id: '1' },
      models: { 'claude-opus-5-5': 'Claude Opus 5.5', 'claude-sonnet-5-5': 'Claude Sonnet 5.5', 'claude-haiku-5-5': 'Claude Haiku 5.5', 'claude-fable-5-2': 'Claude Fable 5.2' },
      efforts: ['low', 'medium', 'high', 'xhigh', 'max'],
      urls: { base: 'https://easydev.example.com', webhook: 'https://easydev.example.com/api/github/webhook' },
    });
  }
  if (path === '/api/admin/claude/test') return json({ ok: true, model: 'claude-opus-5-5 (demo)' });
  if (path.startsWith('/api/admin/providers')) {
    return json({
      presets: { slack: { label: 'Slack', restrictions: ['team_id'], docs: 'https://api.slack.com/authentication/sign-in-with-slack', kind: 'oidc' }, google: { label: 'Google', restrictions: ['hosted_domain'], docs: 'https://developers.google.com/identity/openid-connect/openid-connect', kind: 'oidc' } },
      providers: [{ id: 1, type: 'slack', name: 'Slack', clientId: '1234.5678', clientSecretSet: true, config: { team_id: 'T0DEMO' }, enabled: true, sort: 0, callbackUrl: 'https://easydev.example.com/auth/1/callback' }],
    });
  }
  if (path.startsWith('/api/admin/users')) return json({ defaultLimit: 2000000, users: users.map((u) => ({ ...user(u.id), usedToday: u.id * 4321, limit: 2000000, logins: ['Slack'] })) });
  if (path === '/api/admin/usage') return json({ usage: users.map((u) => ({ id: u.id, name: u.name, calls: u.id * 12, input_tokens: u.id * 120000, output_tokens: u.id * 9000, cache_read_tokens: u.id * 300000 })) });
  if (path === '/api/admin/tasks') return json({ tasks: state.tasks.map(summary) });
  if (path === '/api/admin/github/installations') return json({ configured: true, slug: 'easydev-demo', installUrl: 'https://github.com/apps', installations: [{ id: 1, account: 'demo-org', repositories: [{ owner: 'demo-org', name: 'team-site', private: true, description: null, registered: true }] }] });
  if (path.startsWith('/api/admin/repositories')) return json({ repositories: [repository] });
  if (path === '/api/admin/slack/manifest') return json({ yaml: 'display_information:\n  name: "EasyDev"\n# …(demo)\n', json: {}, hasSlackLogin: true });
  if (path === '/api/admin/slack/test') return json({ ok: true, team: 'Demo Workspace' });
  if (path === '/api/admin/github/manifest') return json({ error: { code: 'demo', message: L('デモでは GitHub App は作れません。', 'The demo cannot create a GitHub App.') } }, 400);
  return json({ error: { code: 'demo', message: L('デモでは使えない機能です。', 'This is not available in the demo.') } }, 400);
}

export function installDemo() {
  const realFetch = window.fetch.bind(window);
  window.fetch = async (input: RequestInfo | URL, init?: RequestInit) => {
    const u = new URL(typeof input === 'string' ? input : input instanceof URL ? input.href : input.url, location.href);
    const idx = u.pathname.search(/\/(api|media)\//);
    if (u.origin !== location.origin || idx < 0) return realFetch(input, init);
    const path = u.pathname.slice(idx);
    let body: Record<string, unknown> = {};
    try {
      body = init?.body ? JSON.parse(String(init.body)) : {};
    } catch {
      body = {};
    }
    return handle((init?.method ?? 'GET').toUpperCase(), path, body);
  };
}
