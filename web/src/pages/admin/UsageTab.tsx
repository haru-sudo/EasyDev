import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { get } from '../../lib/api';
import { Spinner } from '../../components/ui';

interface Row { id: number; name: string; calls: number; input_tokens: number; output_tokens: number; cache_read_tokens: number }

export default function UsageTab() {
  const { t } = useTranslation();
  const [rows, setRows] = useState<Row[] | null>(null);
  useEffect(() => {
    get<{ usage: Row[] }>('/api/admin/usage').then((r) => setRows(r.usage));
  }, []);
  if (!rows) return <Spinner />;
  const n = (v: number | string) => Number(v).toLocaleString();
  return (
    <div className="card overflow-x-auto p-0">
      <h2 className="px-4 pt-4 font-semibold">{t('admin.usage.title')}</h2>
      <table className="mt-2 w-full text-sm">
        <thead className="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800">
          <tr>
            <th className="px-3 py-2">{t('admin.users.name')}</th>
            <th className="px-3 py-2 text-right">{t('admin.usage.calls')}</th>
            <th className="px-3 py-2 text-right">{t('admin.usage.input')}</th>
            <th className="px-3 py-2 text-right">{t('admin.usage.output')}</th>
            <th className="px-3 py-2 text-right">{t('admin.usage.cache')}</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
          {rows.map((r) => (
            <tr key={r.id}>
              <td className="px-3 py-2">{r.name}</td>
              <td className="px-3 py-2 text-right tabular-nums">{n(r.calls)}</td>
              <td className="px-3 py-2 text-right tabular-nums">{n(r.input_tokens)}</td>
              <td className="px-3 py-2 text-right tabular-nums">{n(r.output_tokens)}</td>
              <td className="px-3 py-2 text-right tabular-nums">{n(r.cache_read_tokens)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
