import { useEffect, useMemo, useRef, useState } from 'react';
import Markdown from 'react-markdown';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import type { ChatMessage, ContentBlock } from '../lib/types';
import type { AgentState } from '../agent/TaskAgent';
import { Spinner } from './ui';

interface ToolUse { id: string; name: string; input: Record<string, unknown> }

function toolLabel(t: TFunction, tu: { name: string; input: Record<string, unknown> }) {
  const i = tu.input ?? {};
  return t(`task.tools.${tu.name}`, {
    path: String(i.path ?? ''),
    pattern: String(i.pattern ?? ''),
    command: String(i.command ?? ''),
    defaultValue: tu.name,
  });
}

const ICON: Record<string, string> = { list_files: '📂', read_file: '📄', search: '🔍', write_file: '✏️', edit_file: '✏️', delete_file: '🗑️', run_command: '▶️', show_mock_preview: '🖼️' };

function ToolRow({ tu, result, running, output }: { tu: ToolUse; result?: { content: string; is_error?: boolean }; running: boolean; output?: string }) {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const state = running ? 'running' : result ? (result.is_error ? 'error' : 'ok') : 'pending';
  return (
    <div className="my-1 rounded-lg border border-slate-200 bg-slate-50 text-xs dark:border-slate-700 dark:bg-slate-800/60">
      <button className="flex w-full items-center gap-2 px-2.5 py-1.5 text-left" onClick={() => setOpen(!open)}>
        <span>{ICON[tu.name] ?? '🔧'}</span>
        <span className="flex-1 truncate text-slate-700 dark:text-slate-200">{toolLabel(t, tu)}</span>
        {state === 'running' && <Spinner className="h-3 w-3" />}
        {state === 'ok' && <span className="text-emerald-600">✓</span>}
        {state === 'error' && <span className="text-red-600">✕ {t('task.toolError')}</span>}
        <span className="text-slate-400">{open ? '▾' : '▸'}</span>
      </button>
      {open && (
        <pre className="max-h-64 overflow-auto whitespace-pre-wrap border-t border-slate-200 px-2.5 py-2 font-mono text-[11px] text-slate-600 dark:border-slate-700 dark:text-slate-300">
          {result?.content ?? output ?? ''}
        </pre>
      )}
    </div>
  );
}

export default function ChatView({ state, onSend, disabled }: { state: AgentState; onSend: (text: string) => void; disabled: boolean }) {
  const { t } = useTranslation();
  const [text, setText] = useState('');
  const bottom = useRef<HTMLDivElement>(null);

  const results = useMemo(() => {
    const map = new Map<string, { content: string; is_error?: boolean }>();
    for (const m of state.messages) {
      if (m.role !== 'user') continue;
      for (const b of m.content) if (b.type === 'tool_result') map.set((b as { tool_use_id: string }).tool_use_id, b as { content: string; is_error?: boolean });
    }
    return map;
  }, [state.messages]);

  useEffect(() => {
    bottom.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [state.messages.length, state.streaming, state.runningTools]);

  const send = () => {
    const v = text.trim();
    if (!v || disabled) return;
    setText('');
    onSend(v);
  };

  const visibleText = (m: ChatMessage) => m.content.filter((b): b is { type: 'text'; text: string } => b.type === 'text');
  // Offer "OK, go ahead" only after a plan: the AI's latest turn must not have used any tools.
  const showQuickReply = (() => {
    if (state.busy) return false;
    const last = state.messages[state.messages.length - 1];
    if (!last || last.role !== 'assistant') return false;
    for (let i = state.messages.length - 1; i >= 0; i--) {
      const m = state.messages[i];
      if (m.role === 'user' && visibleText(m).length > 0) break;
      if (m.content.some((b) => b.type === 'tool_use')) return false;
    }
    return true;
  })();

  return (
    <div className="flex h-full flex-col">
      <div className="flex-1 space-y-4 overflow-y-auto p-4">
        {state.messages.map((m) => {
          if (m.role === 'user') {
            const texts = visibleText(m);
            if (texts.length === 0) return null;
            return (
              <div key={m.id} className="flex flex-col items-end">
                {m.author && <div className="mb-1 text-xs text-slate-500">{m.author.admin ? t('task.authorAdmin', { name: m.author.name }) : m.author.name}</div>}
                <div className={`max-w-[85%] whitespace-pre-wrap rounded-2xl rounded-br-sm px-4 py-2.5 text-sm text-white ${m.author ? 'bg-amber-600' : 'bg-brand-500'}`}>{texts.map((b) => b.text).join('\n')}</div>
              </div>
            );
          }
          return (
            <div key={m.id} className="max-w-[95%]">
              {m.content.map((b: ContentBlock, i) =>
                b.type === 'text' ? (
                  <div key={i} className="prose-chat text-sm leading-relaxed"><Markdown>{(b as { text: string }).text}</Markdown></div>
                ) : b.type === 'tool_use' ? (
                  <ToolRow key={i} tu={b as unknown as ToolUse} result={results.get((b as { id: string }).id)} running={state.runningTools.includes((b as { id: string }).id)} output={state.commandOutput[(b as { id: string }).id]} />
                ) : null,
              )}
            </div>
          );
        })}
        {state.streaming && (
          <div className="max-w-[95%]">
            {state.streaming.blocks.filter(Boolean).map((b, i) =>
              b.kind === 'text' ? (
                <div key={i} className="prose-chat text-sm leading-relaxed"><Markdown>{b.text}</Markdown></div>
              ) : b.kind === 'tool' ? (
                <div key={i} className="my-1 flex items-center gap-2 rounded-lg border border-dashed border-slate-300 px-2.5 py-1.5 text-xs text-slate-500 dark:border-slate-600">
                  <Spinner className="h-3 w-3" /> {ICON[b.name ?? ''] ?? '🔧'} {t(`task.tools.${b.name}`, { path: '…', pattern: '…', command: '…', defaultValue: b.name })}
                </div>
              ) : null,
            )}
            {state.streaming.blocks.filter(Boolean).length === 0 && (
              <div className="flex items-center gap-2 text-sm text-slate-500"><Spinner /> {t('task.thinking')}</div>
            )}
          </div>
        )}
        {state.busy && !state.streaming && (
          <div className="flex items-center gap-2 text-sm text-slate-500"><Spinner /> {t('task.working')}</div>
        )}
        <div ref={bottom} />
      </div>
      <div className="border-t border-slate-200 p-3 dark:border-slate-800">
        {showQuickReply && !disabled && (
          <div className="mb-2 flex gap-2">
            <button className="rounded-full border border-brand-500 px-3 py-1 text-xs text-brand-600 hover:bg-brand-50 dark:hover:bg-slate-800" onClick={() => onSend(t('task.approvePlan'))}>✓ {t('task.approvePlan')}</button>
          </div>
        )}
        <div className="flex items-end gap-2">
          <textarea
            className="input max-h-48 min-h-[44px] flex-1 resize-y"
            rows={2}
            placeholder={t('task.inputPlaceholder')}
            value={text}
            disabled={disabled}
            onChange={(e) => setText(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                send();
              }
            }}
          />
          <button className="btn-primary h-[44px]" onClick={send} disabled={disabled || !text.trim()}>{t('task.send')}</button>
        </div>
      </div>
    </div>
  );
}
