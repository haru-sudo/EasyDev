// EasyDev Slack API mock. Runs inside the WebContainer next to the member's bot.
// - Answers the Slack Web API calls the bot makes (chat.postMessage, views.open, ...)
// - Lets the preview UI send messages, slash commands and button clicks to the bot
//   as signed Slack HTTP requests.
'use strict';
const http = require('http');
const crypto = require('crypto');
const { URL } = require('url');

const PORT = Number(process.env.MOCK_PORT || 3999);
const BOT_URL = process.env.BOT_URL || 'http://localhost:3000/slack/events';
const SECRET = process.env.SLACK_SIGNING_SECRET || 'easydev-mock-signing-secret';

const team = { id: 'T0EASYDEV', name: 'Demo Workspace', domain: 'demo' };
const bot = { user_id: 'U0BOT', bot_id: 'B0BOT', name: 'bot' };
const users = {
  U0YOU: { id: 'U0YOU', name: 'you', real_name: 'You', profile: { display_name: 'You', real_name: 'You', email: 'you@example.com' } },
  U0TANAKA: { id: 'U0TANAKA', name: 'tanaka', real_name: 'Hana Tanaka', profile: { display_name: 'Hana', real_name: 'Hana Tanaka', email: 'tanaka@example.com' } },
  U0SATO: { id: 'U0SATO', name: 'sato', real_name: 'Taro Sato', profile: { display_name: 'Taro', real_name: 'Taro Sato', email: 'sato@example.com' } },
  U0BOT: { id: 'U0BOT', name: 'bot', real_name: 'Bot', is_bot: true, profile: { display_name: 'Bot', real_name: 'Bot' } },
};
const channels = {
  C0GENERAL: { id: 'C0GENERAL', name: 'general', is_channel: true, is_member: true },
  C0RANDOM: { id: 'C0RANDOM', name: 'random', is_channel: true, is_member: true },
  D0YOU: { id: 'D0YOU', is_im: true, user: 'U0YOU' },
};

const state = { messages: [], modal: null, log: [], version: 0 };
let tsCounter = Math.floor(Date.now() / 1000);
const nextTs = () => `${++tsCounter}.000100`;

function bump(entry) {
  state.version++;
  if (entry) {
    state.log.push({ at: Date.now(), ...entry });
    if (state.log.length > 200) state.log.shift();
  }
}

function addMessage(m) {
  const msg = { ts: nextTs(), channel: 'C0GENERAL', reactions: [], ...m };
  state.messages.push(msg);
  if (state.messages.length > 500) state.messages.shift();
  bump();
  return msg;
}

function readBody(req) {
  return new Promise((resolve) => {
    let data = '';
    req.on('data', (c) => (data += c));
    req.on('end', () => resolve(data));
  });
}

function parseArgs(raw, contentType) {
  if (!raw) return {};
  if ((contentType || '').includes('application/json')) {
    try { return JSON.parse(raw); } catch { return {}; }
  }
  const out = {};
  for (const [k, v] of new URLSearchParams(raw)) out[k] = v;
  for (const k of ['blocks', 'attachments', 'view']) {
    if (typeof out[k] === 'string') { try { out[k] = JSON.parse(out[k]); } catch { /* keep */ } }
  }
  return out;
}

function send(res, status, body) {
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Headers': '*',
    'Access-Control-Allow-Methods': 'GET,POST,OPTIONS',
    'Cross-Origin-Resource-Policy': 'cross-origin',
  });
  res.end(JSON.stringify(body));
}

// ---- Slack Web API ---------------------------------------------------------
function api(method, a) {
  bump({ kind: 'api', method });
  switch (method) {
    case 'auth.test':
      return { ok: true, url: 'https://demo.slack.com/', team: team.name, user: bot.name, team_id: team.id, user_id: bot.user_id, bot_id: bot.bot_id };
    case 'chat.postMessage': {
      const m = addMessage({ channel: a.channel || 'C0GENERAL', text: a.text || '', blocks: a.blocks || null, attachments: a.attachments || null, thread_ts: a.thread_ts || null, user: bot.user_id, bot_id: bot.bot_id, username: a.username || null, icon_emoji: a.icon_emoji || null });
      return { ok: true, channel: m.channel, ts: m.ts, message: m };
    }
    case 'chat.postEphemeral': {
      const m = addMessage({ channel: a.channel || 'C0GENERAL', text: a.text || '', blocks: a.blocks || null, user: bot.user_id, bot_id: bot.bot_id, ephemeral: true, thread_ts: a.thread_ts || null });
      return { ok: true, message_ts: m.ts };
    }
    case 'chat.update': {
      const m = state.messages.find((x) => x.ts === a.ts);
      if (!m) return { ok: false, error: 'message_not_found' };
      if (a.text !== undefined) m.text = a.text;
      if (a.blocks !== undefined) m.blocks = a.blocks;
      m.edited = true;
      bump();
      return { ok: true, channel: m.channel, ts: m.ts, text: m.text };
    }
    case 'chat.delete': {
      state.messages = state.messages.filter((x) => x.ts !== a.ts);
      bump();
      return { ok: true, channel: a.channel, ts: a.ts };
    }
    case 'chat.getPermalink':
      return { ok: true, channel: a.channel, permalink: `https://demo.slack.com/archives/${a.channel}/p${String(a.message_ts).replace('.', '')}` };
    case 'reactions.add': {
      const m = state.messages.find((x) => x.ts === a.timestamp);
      if (m && !m.reactions.includes(a.name)) m.reactions.push(a.name);
      bump();
      return { ok: true };
    }
    case 'reactions.remove': {
      const m = state.messages.find((x) => x.ts === a.timestamp);
      if (m) m.reactions = m.reactions.filter((r) => r !== a.name);
      bump();
      return { ok: true };
    }
    case 'users.info': {
      const u = users[a.user];
      return u ? { ok: true, user: u } : { ok: false, error: 'user_not_found' };
    }
    case 'users.list':
      return { ok: true, members: Object.values(users), response_metadata: { next_cursor: '' } };
    case 'users.lookupByEmail': {
      const u = Object.values(users).find((x) => x.profile.email === a.email);
      return u ? { ok: true, user: u } : { ok: false, error: 'users_not_found' };
    }
    case 'conversations.info': {
      const c = channels[a.channel];
      return c ? { ok: true, channel: c } : { ok: false, error: 'channel_not_found' };
    }
    case 'conversations.list':
      return { ok: true, channels: Object.values(channels).filter((c) => c.is_channel), response_metadata: { next_cursor: '' } };
    case 'conversations.members':
      return { ok: true, members: ['U0YOU', 'U0TANAKA', 'U0SATO', 'U0BOT'], response_metadata: { next_cursor: '' } };
    case 'conversations.open':
      return { ok: true, channel: { id: 'D0YOU' } };
    case 'conversations.history':
      return { ok: true, messages: state.messages.filter((m) => m.channel === a.channel && !m.thread_ts).slice(-100).reverse(), has_more: false };
    case 'conversations.replies':
      return { ok: true, messages: state.messages.filter((m) => m.ts === a.ts || m.thread_ts === a.ts), has_more: false };
    case 'views.open':
    case 'views.push':
    case 'views.update':
    case 'views.publish':
      if (method !== 'views.publish') state.modal = { id: 'V' + nextTs().replace('.', ''), view: a.view };
      bump();
      return { ok: true, view: { id: state.modal ? state.modal.id : 'V0HOME', ...a.view } };
    case 'apps.connections.open':
      return { ok: false, error: 'socket_mode_not_supported_in_preview' };
    default:
      return { ok: true, warning: 'easydev_mock_generic_response' };
  }
}

// ---- Requests to the bot --------------------------------------------------
async function deliver(body, contentType) {
  const ts = Math.floor(Date.now() / 1000).toString();
  const sig = 'v0=' + crypto.createHmac('sha256', SECRET).update(`v0:${ts}:${body}`).digest('hex');
  try {
    const r = await fetch(BOT_URL, {
      method: 'POST',
      headers: { 'Content-Type': contentType, 'X-Slack-Request-Timestamp': ts, 'X-Slack-Signature': sig },
      body,
    });
    const text = await r.text();
    bump({ kind: 'deliver', status: r.status });
    return { status: r.status, text };
  } catch (e) {
    bump({ kind: 'deliver_error', error: String(e) });
    return { status: 0, text: String(e) };
  }
}

function eventEnvelope(event) {
  return JSON.stringify({
    token: 'mock', team_id: team.id, api_app_id: 'A0EASYDEV', type: 'event_callback',
    event_id: 'Ev' + Date.now(), event_time: Math.floor(Date.now() / 1000),
    authorizations: [{ team_id: team.id, user_id: bot.user_id, is_bot: true }], event,
  });
}

const responseUrls = new Map();
function responseUrl(channel) {
  const id = crypto.randomBytes(6).toString('hex');
  responseUrls.set(id, channel);
  return `http://localhost:${PORT}/response/${id}`;
}

function showAck(text, channel) {
  // Bolt acks with an empty body or a JSON message.
  if (!text) return;
  try {
    const j = JSON.parse(text);
    if (j && (j.text || j.blocks)) addMessage({ channel, text: j.text || '', blocks: j.blocks || null, user: bot.user_id, bot_id: bot.bot_id, ephemeral: j.response_type !== 'in_channel' });
    if (j && j.response_action === 'errors') state.modalErrors = j.errors;
    if (j && (j.response_action === 'clear')) state.modal = null;
  } catch {
    if (text.trim()) addMessage({ channel, text, user: bot.user_id, bot_id: bot.bot_id, ephemeral: true });
  }
}

async function ui(path, a) {
  const channel = a.channel || 'C0GENERAL';
  const user = a.user || 'U0YOU';
  if (path === '/ui/message') {
    const m = addMessage({ channel, text: a.text || '', user, thread_ts: a.thread_ts || null });
    const ev = { type: 'message', channel, user, text: m.text, ts: m.ts, event_ts: m.ts, channel_type: channel.startsWith('D') ? 'im' : 'channel', ...(m.thread_ts ? { thread_ts: m.thread_ts } : {}) };
    await deliver(eventEnvelope(ev), 'application/json');
    if (m.text.includes(`<@${bot.user_id}>`)) {
      await deliver(eventEnvelope({ ...ev, type: 'app_mention' }), 'application/json');
    }
    return { ok: true };
  }
  if (path === '/ui/command') {
    const params = new URLSearchParams({
      token: 'mock', team_id: team.id, team_domain: team.domain, channel_id: channel, channel_name: (channels[channel] || {}).name || 'general',
      user_id: user, user_name: users[user].name, command: a.command, text: a.text || '', api_app_id: 'A0EASYDEV',
      response_url: responseUrl(channel), trigger_id: 'trigger.' + Date.now(),
    });
    addMessage({ channel, text: `${a.command} ${a.text || ''}`.trim(), user, command: true });
    const r = await deliver(params.toString(), 'application/x-www-form-urlencoded');
    showAck(r.text, channel);
    return { ok: r.status >= 200 && r.status < 300, status: r.status };
  }
  if (path === '/ui/action') {
    const msg = state.messages.find((m) => m.ts === a.message_ts);
    const payload = {
      type: 'block_actions', team: { id: team.id, domain: team.domain }, user: { id: user, name: users[user].name },
      api_app_id: 'A0EASYDEV', token: 'mock', trigger_id: 'trigger.' + Date.now(),
      container: msg ? { type: 'message', message_ts: msg.ts, channel_id: msg.channel, is_ephemeral: !!msg.ephemeral } : { type: 'view', view_id: state.modal && state.modal.id },
      channel: msg ? { id: msg.channel, name: (channels[msg.channel] || {}).name } : undefined,
      message: msg ? { ts: msg.ts, text: msg.text, blocks: msg.blocks, user: msg.user, type: 'message' } : undefined,
      view: !msg && state.modal ? { id: state.modal.id, ...state.modal.view } : undefined,
      response_url: responseUrl(msg ? msg.channel : channel),
      actions: [{ type: a.type || 'button', action_id: a.action_id, block_id: a.block_id, value: a.value, text: a.text ? { type: 'plain_text', text: a.text } : undefined, selected_option: a.selected_option, action_ts: String(Date.now() / 1000) }],
    };
    const r = await deliver(new URLSearchParams({ payload: JSON.stringify(payload) }).toString(), 'application/x-www-form-urlencoded');
    showAck(r.text, msg ? msg.channel : channel);
    return { ok: true, status: r.status };
  }
  if (path === '/ui/view_submission') {
    if (!state.modal) return { ok: false, error: 'no_modal' };
    const view = { id: state.modal.id, ...state.modal.view, state: { values: a.values || {} } };
    state.modalErrors = null;
    const payload = { type: 'view_submission', team: { id: team.id }, user: { id: user, name: users[user].name }, api_app_id: 'A0EASYDEV', token: 'mock', trigger_id: 'trigger.' + Date.now(), view };
    const r = await deliver(new URLSearchParams({ payload: JSON.stringify(payload) }).toString(), 'application/x-www-form-urlencoded');
    let keep = false;
    try { const j = JSON.parse(r.text || '{}'); keep = j.response_action === 'errors' || j.response_action === 'update' || j.response_action === 'push'; if (j.response_action === 'errors') state.modalErrors = j.errors; if (j.view) state.modal = { id: state.modal.id, view: j.view }; } catch { /* empty ack */ }
    if (!keep) state.modal = null;
    bump();
    return { ok: true, status: r.status };
  }
  if (path === '/ui/close_modal') {
    state.modal = null;
    bump();
    return { ok: true };
  }
  if (path === '/ui/reset') {
    state.messages = [];
    state.modal = null;
    bump();
    return { ok: true };
  }
  return { ok: false, error: 'unknown_ui_endpoint' };
}

http.createServer(async (req, res) => {
  if (req.method === 'OPTIONS') return send(res, 204, {});
  const url = new URL(req.url, `http://localhost:${PORT}`);
  const raw = await readBody(req);
  const args = parseArgs(raw, req.headers['content-type']);
  if (url.pathname === '/state') return send(res, 200, { ...state, users, channels, team, bot });
  if (url.pathname.startsWith('/api/')) return send(res, 200, api(url.pathname.slice(5), { ...Object.fromEntries(url.searchParams), ...args }));
  if (url.pathname.startsWith('/response/')) {
    const channel = responseUrls.get(url.pathname.slice(10)) || 'C0GENERAL';
    if (args.delete_original) return send(res, 200, { ok: true });
    if (args.replace_original && args.text !== undefined) {
      const last = [...state.messages].reverse().find((m) => m.channel === channel && m.bot_id);
      if (last) { last.text = args.text; last.blocks = args.blocks || null; bump(); return send(res, 200, { ok: true }); }
    }
    addMessage({ channel, text: args.text || '', blocks: args.blocks || null, user: bot.user_id, bot_id: bot.bot_id, ephemeral: args.response_type !== 'in_channel' });
    return send(res, 200, { ok: true });
  }
  if (url.pathname.startsWith('/ui/')) return send(res, 200, await ui(url.pathname, args));
  send(res, 404, { ok: false, error: 'not_found' });
}).listen(PORT, () => console.log(`[easydev] Slack mock listening on ${PORT}`));
