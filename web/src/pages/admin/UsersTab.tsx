import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { get, patch, post } from '../../lib/api';
import type { User } from '../../lib/types';
import { Alert, Spinner } from '../../components/ui';

type Row = User & { usedToday: number; limit: number; logins: string[] };

export default function UsersTab() {
  const { t } = useTranslation();
  const [users, setUsers] = useState<Row[] | null>(null);
  const [defaultLimit, setDefaultLimit] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const apply = (r: { users: Row[]; defaultLimit?: number }) => {
    setUsers(r.users);
    if (r.defaultLimit !== undefined) setDefaultLimit(String(r.defaultLimit));
  };
  useEffect(() => {
    get<{ users: Row[]; defaultLimit: number }>('/api/admin/users').then(apply);
  }, []);
  const update = async (id: number, body: Record<string, unknown>) => {
    setError(null);
    setNotice(null);
    try {
      apply(await patch<{ users: Row[]; defaultLimit: number }>(`/api/admin/users/${id}`, body));
    } catch (e) {
      setError((e as Error).message);
    }
  };
  const bulk = async () => {
    if (!confirm(t('admin.users.bulkConfirm', { limit: Number(defaultLimit).toLocaleString() }))) return;
    setError(null);
    try {
      apply(await post<{ users: Row[]; defaultLimit: number }>('/api/admin/users/limit', { limit: Number(defaultLimit) }));
      setNotice(t('admin.users.bulkDone'));
    } catch (e) {
      setError((e as Error).message);
    }
  };
  if (!users) return <Spinner />;
  return (
    <div className="space-y-3">
      {error && <Alert kind="error">{error}</Alert>}
      {notice && <Alert kind="success">{notice}</Alert>}
      <div className="card flex flex-wrap items-end gap-3">
        <label className="block">
          <span className="label">{t('admin.users.bulkLabel')}</span>
          <input className="input w-48" type="number" min={0} step={100000} value={defaultLimit} onChange={(e) => setDefaultLimit(e.target.value)} />
        </label>
        <button className="btn-primary" disabled={defaultLimit === ''} onClick={bulk}>{t('admin.users.bulkApply')}</button>
        <p className="help w-full">{t('admin.users.bulkHelp')}</p>
      </div>
      <div className="card overflow-x-auto p-0">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800">
            <tr>
              <th className="px-3 py-2">{t('admin.users.name')}</th>
              <th className="px-3 py-2">{t('admin.users.logins')}</th>
              <th className="px-3 py-2">{t('admin.users.role')}</th>
              <th className="px-3 py-2">{t('admin.users.status')}</th>
              <th className="px-3 py-2">{t('admin.users.usage')}</th>
              <th className="px-3 py-2">{t('admin.users.limit')}</th>
              <th className="px-3 py-2"></th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
            {users.map((u) => (
              <tr key={u.id} className={u.status === 'pending' ? 'bg-amber-50 dark:bg-amber-950/40' : ''}>
                <td className="px-3 py-2">
                  <div className="font-medium">{u.name} {u.slackLinked && <span title="Slack">💬</span>}</div>
                  <div className="text-xs text-slate-500">{u.email}</div>
                </td>
                <td className="px-3 py-2 text-xs">{[...u.logins, ...(u.hasPassword ? ['password'] : [])].join(', ')}</td>
                <td className="px-3 py-2">{t(`admin.users.roles.${u.role}`)}</td>
                <td className="px-3 py-2">{t(`admin.users.statuses.${u.status}`)}</td>
                <td className="px-3 py-2 text-xs">{u.usedToday.toLocaleString()}</td>
                <td className="px-3 py-2">
                  <input className="input w-28 py-1 text-xs" type="number" min={0} placeholder={t('admin.users.defaultLimit')} defaultValue={u.dailyTokenLimit ?? ''} onBlur={(e) => update(u.id, { dailyTokenLimit: e.target.value === '' ? null : Number(e.target.value) })} />
                </td>
                <td className="space-x-1 whitespace-nowrap px-3 py-2 text-right">
                  {u.status === 'pending' && <button className="btn-primary py-1 text-xs" onClick={() => update(u.id, { status: 'active' })}>{t('admin.users.approve')}</button>}
                  {u.status === 'active' && <button className="btn-ghost py-1 text-xs" onClick={() => update(u.id, { status: 'disabled' })}>{t('admin.users.disable')}</button>}
                  {u.status === 'disabled' && <button className="btn-ghost py-1 text-xs" onClick={() => update(u.id, { status: 'active' })}>{t('admin.users.enable')}</button>}
                  <button className="btn-ghost py-1 text-xs" onClick={() => update(u.id, { role: u.role === 'admin' ? 'member' : 'admin' })}>{u.role === 'admin' ? t('admin.users.makeMember') : t('admin.users.makeAdmin')}</button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
