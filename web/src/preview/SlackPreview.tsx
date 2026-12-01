import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Blocks, mrkdwn } from './BlockKit';
import { Spinner } from '../components/ui';

type Obj = Record<string, any>;

interface MockState {
  version: number;
  messages: Obj[];
  modal: { id: string; view: Obj } | null;
  modalErrors?: Record<string, string> | null;
  users: Record<string, Obj>;
  channels: Record<string, Obj>;
}

/** Slack-like UI talking to the Slack API mock running in the WebContainer. */
export default function SlackPreview({ mockUrl }: { mockUrl: string }) {
  const { t } = useTranslation();
  const [state, setState] = useState<MockState | null>(null);
  const [channel, setChannel] = useState('C0GENERAL');
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const modalValues = useRef<Record<string, Record<string, Obj>>>({});
  const bottom = useRef<HTMLDivElement>(null);
  const base = mockUrl.replace(/\/$/, '');

  useEffect(() => {
    let alive = true;
    let version = -1;
    const poll = async () => {
      try {
        const r = await fetch(base + '/state');
        const s = (await r.json()) as MockState;
        if (alive && s.version !== version) {
          version = s.version;
          setState(s);
        }
      } catch {
        /* mock not ready */
      }
      if (alive) setTimeout(poll, 700);
    };
    poll();
    return () => {
      alive = false;
    };
  }, [base]);

  useEffect(() => bottom.current?.scrollIntoView({ block: 'end' }), [state?.messages.length]);

  const call = (path: string, body: Obj) => fetch(base + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });

  const send = async () => {
    const v = text.trim();
    if (!v) return;
    setSending(true);
    setText('');
    try {
      if (v.startsWith('/')) {
        const [command, ...rest] = v.split(' ');
        await call('/ui/command', { channel, command, text: rest.join(' ') });
      } else {
        await call('/ui/message', { channel, text: v });
      }
    } finally {
      setSending(false);
    }
  };

  if (!state) return <div className="flex items-center gap-2 p-6 text-sm text-slate-500"><Spinner /> {t('preview.slack.waiting')}</div>;
  const chans = Object.values(state.channels).filter((c) => c.is_channel || c.is_im);
  const msgs = state.messages.filter((m) => m.channel === channel);
  const name = (uid: string) => (uid === 'U0YOU' ? t('preview.slack.you') : state.users[uid]?.profile?.display_name ?? uid);
  const chName = (c: Obj) => (c.is_im ? `@${t('preview.slack.bot')} (DM)` : `# ${c.name}`);

  return (
    <div className="relative flex h-full min-h-[420px] overflow-hidden rounded-lg border border-slate-300 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
      <aside className="w-40 shrink-0 bg-[#3f0e40] p-2 text-sm text-white/80">
        <div className="mb-3 px-2 font-bold text-white">Demo Workspace</div>
        {chans.map((c) => (
          <button key={c.id} onClick={() => setChannel(c.id)} className={`block w-full truncate rounded-sm px-2 py-1 text-left ${channel === c.id ? 'bg-[#1164a3] text-white' : 'hover:bg-white/10'}`}>{chName(c)}</button>
        ))}
        <button className="mt-4 px-2 text-xs text-white/60 underline" onClick={() => call('/ui/reset', {})}>{t('preview.slack.reset')}</button>
      </aside>
      <section className="flex min-w-0 flex-1 flex-col">
        <div className="border-b border-slate-200 px-4 py-2 text-sm font-bold dark:border-slate-700">{chName(state.channels[channel] ?? {})}</div>
        <div className="bg-amber-50 px-4 py-1 text-[11px] text-amber-800 dark:bg-amber-950 dark:text-amber-200">{t('preview.slack.demoNote')}</div>
        <div className="flex-1 space-y-3 overflow-y-auto px-4 py-3">
          {msgs.map((m) => (
            <div key={m.ts} className={`flex gap-2 ${m.ephemeral ? 'rounded-sm bg-slate-50 p-1 dark:bg-slate-800' : ''}`}>
              <div className={`mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-sm text-xs font-bold text-white ${m.bot_id ? 'bg-emerald-600' : 'bg-sky-600'}`}>{m.bot_id ? 'B' : name(m.user).slice(0, 1)}</div>
              <div className="min-w-0 flex-1">
                <div className="text-sm font-bold">{m.bot_id ? m.username ?? t('preview.slack.bot') : name(m.user)} {m.bot_id && <span className="rounded-sm bg-slate-200 px-1 text-[10px] font-normal text-slate-600">APP</span>}</div>
                {m.ephemeral && <div className="text-[10px] text-slate-500">👁 {t('preview.slack.ephemeral')}</div>}
                {m.blocks?.length ? (
                  <Blocks blocks={m.blocks} ctx={{ onAction: (a) => call('/ui/action', { ...a, message_ts: m.ts, channel }) }} />
                ) : (
                  <div className="text-sm">{mrkdwn(String(m.text ?? ''))}</div>
                )}
                {m.reactions?.length > 0 && <div className="mt-1 flex gap-1">{m.reactions.map((r: string) => <span key={r} className="rounded-full border border-slate-300 px-1.5 text-xs">:{r}:</span>)}</div>}
              </div>
            </div>
          ))}
          <div ref={bottom} />
        </div>
        <div className="border-t border-slate-200 p-2 dark:border-slate-700">
          <div className="flex gap-2">
            <input className="input" placeholder={t('preview.slack.messagePlaceholder', { channel: state.channels[channel]?.name ?? 'dm' })} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && !e.nativeEvent.isComposing && send()} />
            <button className="btn-primary" disabled={sending} onClick={send}>{t('preview.slack.send')}</button>
          </div>
        </div>
      </section>
      {state.modal && (
        <div className="absolute inset-0 z-10 flex items-center justify-center bg-black/40" onClick={() => call('/ui/close_modal', {})}>
          <div className="w-full max-w-md rounded-lg bg-white p-4 shadow-xl dark:bg-slate-900" onClick={(e) => e.stopPropagation()}>
            <div className="mb-3 text-lg font-bold">{state.modal.view.title?.text}</div>
            <Blocks
              blocks={state.modal.view.blocks ?? []}
              ctx={{
                onAction: (a) => call('/ui/action', { ...a }),
                setValue: (b, a, v) => {
                  modalValues.current[b] = { ...(modalValues.current[b] ?? {}), [a]: v };
                },
              }}
            />
            {state.modalErrors && <div className="mt-2 text-sm text-red-600">{Object.values(state.modalErrors).join(' / ')}</div>}
            <div className="mt-4 flex justify-end gap-2">
              <button className="btn-secondary" onClick={() => call('/ui/close_modal', {})}>{state.modal.view.close?.text ?? t('common.cancel')}</button>
              {state.modal.view.submit && <button className="btn-primary" onClick={() => call('/ui/view_submission', { values: modalValues.current })}>{state.modal.view.submit.text ?? t('preview.slack.submit')}</button>}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
