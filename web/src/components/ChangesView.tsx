import { useMemo, useState } from 'react';
import { diffLines } from 'diff';
import { useTranslation } from 'react-i18next';
import type { Workspace } from '../sandbox/workspace';

export default function ChangesView({ ws, version }: { ws: Workspace; version: number }) {
  const { t } = useTranslation();
  // eslint-disable-next-line react-hooks/exhaustive-deps
  const changes = useMemo(() => ws.changes(), [ws, version]);
  const [selected, setSelected] = useState<string | null>(null);
  const current = changes.find((c) => c.path === selected) ?? changes[0];

  if (changes.length === 0) return <div className="p-6 text-sm text-slate-500">{t('task.noChanges')}</div>;
  const badge = { added: 'bg-emerald-100 text-emerald-800', modified: 'bg-sky-100 text-sky-800', deleted: 'bg-red-100 text-red-800' };

  return (
    <div className="flex h-full flex-col">
      <ul className="max-h-40 overflow-y-auto border-b border-slate-200 p-2 text-sm dark:border-slate-800">
        {changes.map((c) => (
          <li key={c.path}>
            <button onClick={() => setSelected(c.path)} className={`flex w-full items-center gap-2 rounded-sm px-2 py-1 text-left ${current?.path === c.path ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-900'}`}>
              <span className={`rounded-sm px-1.5 text-[10px] font-semibold ${badge[c.kind]}`}>{t(`task.${c.kind}`)}</span>
              <span className="truncate font-mono text-xs">{c.path}</span>
            </button>
          </li>
        ))}
      </ul>
      {current && (
        <div className="flex-1 overflow-auto font-mono text-xs">
          {current.binary ? (
            <div className="p-4 text-slate-500">{t('task.binary')}</div>
          ) : (
            diffLines(current.before ?? '', current.after ?? '').map((part, i) => {
              const cls = part.added ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200' : part.removed ? 'bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-200' : 'text-slate-500';
              const prefix = part.added ? '+ ' : part.removed ? '- ' : '  ';
              let lines = part.value.replace(/\n$/, '').split('\n');
              if (!part.added && !part.removed && lines.length > 8) lines = [...lines.slice(0, 3), '⋯', ...lines.slice(-3)];
              return (
                <pre key={i} className={`whitespace-pre-wrap px-3 ${cls}`}>
                  {lines.map((l) => (l === '⋯' ? '  ⋯\n' : prefix + l + '\n')).join('')}
                </pre>
              );
            })
          )}
        </div>
      )}
    </div>
  );
}
