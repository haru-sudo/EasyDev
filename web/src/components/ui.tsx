import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { DisplayStatus, TaskSummary } from '../lib/types';

export function Spinner({ className = 'h-4 w-4' }: { className?: string }) {
  return <span className={`inline-block animate-spin rounded-full border-2 border-current border-t-transparent ${className}`} aria-hidden />;
}

export function Field({ label, help, children }: { label: string; help?: ReactNode; children: ReactNode }) {
  return (
    <label className="block">
      <span className="label">{label}</span>
      {children}
      {help && <span className="help block">{help}</span>}
    </label>
  );
}

export function Alert({ kind = 'info', children }: { kind?: 'info' | 'error' | 'success' | 'warn'; children: ReactNode }) {
  const cls = {
    info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100',
    error: 'border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100',
    warn: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100',
  }[kind];
  return <div className={`rounded-lg border px-3.5 py-2.5 text-sm ${cls}`}>{children}</div>;
}

const STATUS_COLORS: Record<DisplayStatus, string> = {
  drafting: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
  waiting_review: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-100',
  in_review: 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-100',
  changes_requested: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-100',
  approved: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-100',
  merged: 'bg-violet-100 text-violet-800 dark:bg-violet-900 dark:text-violet-100',
  closed: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
};

export function StatusBadge({ status }: { status: DisplayStatus }) {
  const { t } = useTranslation();
  return <span title={t(`status.help.${status}`)} className={`inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_COLORS[status]}`}>{t(`status.${status}`)}</span>;
}

export function ChecksBadge({ state }: { state: TaskSummary['checksState'] }) {
  const { t } = useTranslation();
  if (!state) return null;
  const cls = { running: 'text-amber-700 dark:text-amber-300', success: 'text-emerald-700 dark:text-emerald-300', failure: 'text-red-700 dark:text-red-300', neutral: 'text-slate-500' }[state];
  const icon = { running: '●', success: '✓', failure: '✕', neutral: '–' }[state];
  return <span className={`text-xs font-medium ${cls}`}>{icon} {t(`status.checks.${state}`)}</span>;
}

/** Work → Review → Approved → Live */
export function StatusStepper({ status }: { status: DisplayStatus }) {
  const { t } = useTranslation();
  const order = ['drafting', 'review', 'approved', 'merged'] as const;
  const current =
    status === 'drafting' ? 0 : status === 'approved' ? 2 : status === 'merged' ? 3 : status === 'closed' ? -1 : 1;
  return (
    <ol className="flex items-center gap-1 text-xs">
      {order.map((step, i) => {
        const done = current > i;
        const active = current === i;
        const warn = active && status === 'changes_requested';
        return (
          <li key={step} className="flex items-center gap-1">
            <span
              className={`flex h-6 items-center rounded-full px-2.5 font-medium ${
                warn ? 'bg-orange-500 text-white' : active ? 'bg-brand-500 text-white' : done ? 'bg-brand-100 text-brand-700 dark:bg-brand-700 dark:text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-800'
              }`}
            >
              {done ? '✓ ' : ''}
              {warn ? t('status.changes_requested') : t(`status.steps.${step}`)}
            </span>
            {i < order.length - 1 && <span className="text-slate-300">›</span>}
          </li>
        );
      })}
    </ol>
  );
}

export function timeAgo(unix: number, locale: string): string {
  const diff = Date.now() / 1000 - unix;
  const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
  if (diff < 60) return rtf.format(-Math.round(diff), 'second');
  if (diff < 3600) return rtf.format(-Math.round(diff / 60), 'minute');
  if (diff < 86400) return rtf.format(-Math.round(diff / 3600), 'hour');
  return rtf.format(-Math.round(diff / 86400), 'day');
}

export function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
      <div className="card max-h-[90vh] w-full max-w-2xl overflow-y-auto" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal>
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg font-semibold">{title}</h2>
          <button className="btn-ghost px-2" onClick={onClose} aria-label="close">✕</button>
        </div>
        {children}
      </div>
    </div>
  );
}
