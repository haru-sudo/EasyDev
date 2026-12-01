import { useState } from 'react';
import Markdown from 'react-markdown';
import { useTranslation } from 'react-i18next';
import type { PrEvent, TaskDetail } from '../lib/types';
import { ChecksBadge, Spinner, StatusBadge, StatusStepper, timeAgo } from './ui';

/** @param technical show GitHub details (PR number/link) — for the admin team only */
export default function ReviewPanel({ detail, technical = false, onSync, onAskFix }: { detail: TaskDetail; technical?: boolean; onSync: () => Promise<void>; onAskFix: (body: string) => void }) {
  const { t, i18n } = useTranslation();
  const [syncing, setSyncing] = useState(false);
  const task = detail.task;
  const sync = async () => {
    setSyncing(true);
    try {
      await onSync();
    } finally {
      setSyncing(false);
    }
  };
  const label = (e: PrEvent) => t(`task.events.${e.type}`, { actor: e.actor ?? '', path: e.path ?? '', defaultValue: e.type });
  const color = (e: PrEvent) =>
    e.type === 'review_approved' ? 'border-emerald-400' : e.type === 'review_changes_requested' ? 'border-orange-400' : e.type === 'submitted' ? 'border-brand-500' : 'border-slate-300';

  return (
    <div className="h-full space-y-4 overflow-y-auto p-4">
      <div className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <StatusBadge status={task.status} />
          <ChecksBadge state={task.checksState} />
          {technical && task.prUrl && <a className="text-xs text-brand-600 underline" href={task.prUrl} target="_blank" rel="noreferrer">PR #{task.prNumber} ↗</a>}
          {task.prNumber && (
            <button className="btn-ghost ml-auto text-xs" onClick={sync} disabled={syncing}>{syncing ? <Spinner className="h-3 w-3" /> : '↻'} {t('task.sync')}</button>
          )}
        </div>
        <StatusStepper status={task.status} />
        <p className="text-sm text-slate-600 dark:text-slate-300">{t(`status.help.${task.status}`)}</p>
      </div>
      {detail.events.length === 0 ? (
        <p className="text-sm text-slate-500">{t('task.noEvents')}</p>
      ) : (
        <ol className="space-y-3">
          {detail.events.map((e, i) => (
            <li key={i} className={`border-l-4 pl-3 ${color(e)}`}>
              <div className="flex items-center gap-2 text-xs text-slate-500">
                <span className="font-medium text-slate-700 dark:text-slate-200">{label(e)}</span>
                <span>{timeAgo(e.created_at, i18n.language)}</span>
                {technical && e.url && <a href={e.url} target="_blank" rel="noreferrer" className="underline">GitHub ↗</a>}
              </div>
              {e.body && e.type !== 'submitted' && (
                <div className="prose-chat mt-1 text-sm"><Markdown>{e.body}</Markdown></div>
              )}
              {e.body && ['review_changes_requested', 'review_comment', 'comment', 'review_commented'].includes(e.type) && task.state !== 'closed' && task.canEdit && (
                <button className="mt-1 text-xs text-brand-600 underline" onClick={() => onAskFix((e.path ? `(${e.path}) ` : '') + e.body)}>🛠 {t('task.askFix')}</button>
              )}
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}
