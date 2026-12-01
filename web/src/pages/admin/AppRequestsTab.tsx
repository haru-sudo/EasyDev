import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Markdown from 'react-markdown';
import { useTranslation } from 'react-i18next';
import { get, post } from '../../lib/api';
import type { AppRequest, Repository } from '../../lib/types';
import { Alert, Field, Spinner, timeAgo } from '../../components/ui';
import { RequestStatus } from '../RequestPage';

function RequestCard({ r, repos, onChange }: { r: AppRequest; repos: Repository[]; onChange: () => void }) {
  const { t, i18n } = useTranslation();
  const nav = useNavigate();
  const [open, setOpen] = useState(r.status === 'pending');
  const [repoId, setRepoId] = useState('');
  const [mode, setMode] = useState<'auto' | 'chat'>('auto');
  const [spec, setSpec] = useState(r.spec ?? '');
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
  const name = r.suggestedRepoName ?? 'new-app';
  const newRepoUrl = `https://github.com/new?name=${encodeURIComponent(name)}&description=${encodeURIComponent(r.title)}&visibility=private`;

  const act = async (fn: () => Promise<unknown>, ok: string) => {
    setBusy(true);
    setMsg(null);
    try {
      await fn();
      setMsg({ kind: 'success', text: ok });
      onChange();
    } catch (e) {
      setMsg({ kind: 'error', text: (e as Error).message });
    } finally {
      setBusy(false);
    }
  };

  const d = r.details;
  return (
    <div className="card space-y-3">
      <button className="flex w-full items-center gap-3 text-left" onClick={() => setOpen(!open)}>
        <span className="flex-1">
          <span className="font-semibold">✨ {r.title}</span>
          <span className="ml-2 text-xs text-slate-500">{t('admin.requests.from', { name: r.userName })} · {timeAgo(r.createdAt, i18n.language)}</span>
        </span>
        <RequestStatus r={r} />
      </button>
      {open && (
        <div className="space-y-4">
          <div className="grid gap-3 text-sm sm:grid-cols-2">
            {(['purpose', 'users', 'features', 'notes'] as const).map((k) => d[k] ? (
              <div key={k}><div className="label">{t(`appRequest.${k}`)}</div><p className="whitespace-pre-wrap">{d[k]}</p></div>
            ) : null)}
            {d.platform && <div><div className="label">{t('appRequest.platform')}</div><p>{t(`appRequest.platforms.${d.platform}`)}</p></div>}
          </div>
          {r.status === 'pending' || r.status === 'approved' ? (
            <div className="space-y-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
              <div className="text-sm font-medium">{t('admin.requests.step1')}</div>
              <a className="btn-secondary" href={newRepoUrl} target="_blank" rel="noreferrer">{t('admin.requests.createRepo')} ↗</a>
              <div className="text-sm font-medium">{t('admin.requests.step2')}</div>
              <Link className="btn-secondary" to="/admin/github">{t('admin.requests.openGithubTab')}</Link>
              <div className="text-sm font-medium">{t('admin.requests.step3')}</div>
              <Field label={t('admin.requests.repository')}>
                <select className="input" value={repoId} onChange={(e) => setRepoId(e.target.value)}>
                  <option value="">{t('admin.requests.chooseRepo')}</option>
                  {repos.map((x) => <option key={x.id} value={x.id}>{x.owner}/{x.name}</option>)}
                </select>
              </Field>
              <fieldset className="space-y-1 text-sm">
                <legend className="label">{t('admin.requests.mode')}</legend>
                <label className="flex items-center gap-2"><input type="radio" checked={mode === 'auto'} onChange={() => setMode('auto')} /> {t('admin.requests.modeAuto')}</label>
                <label className="flex items-center gap-2"><input type="radio" checked={mode === 'chat'} onChange={() => setMode('chat')} /> {t('admin.requests.modeChat')}</label>
              </fieldset>
              <Field label={t('admin.requests.spec')}><textarea className="input min-h-[180px] font-mono text-xs" value={spec} onChange={(e) => setSpec(e.target.value)} /></Field>
              <Field label={t('admin.requests.note')}><input className="input" value={note} onChange={(e) => setNote(e.target.value)} /></Field>
              {msg && <Alert kind={msg.kind}>{msg.text}</Alert>}
              <div className="flex flex-wrap justify-between gap-2">
                <button className="btn-primary" disabled={busy || !repoId} onClick={() => act(async () => {
                  const res = await post<{ taskId: number }>(`/api/admin/app-requests/${r.id}/start`, { repositoryId: Number(repoId), mode, spec, note });
                  nav(`/tasks/${res.taskId}`);
                }, t('admin.requests.started'))}>
                  {busy && <Spinner />} {t('admin.requests.start')}
                </button>
                <button className="btn-ghost text-red-600" disabled={busy} onClick={() => {
                  const reason = prompt(t('admin.requests.rejectNote')) ?? null;
                  if (reason !== null) act(() => post(`/api/admin/app-requests/${r.id}/reject`, { note: reason }), t('common.saved'));
                }}>{t('admin.requests.reject')}</button>
              </div>
            </div>
          ) : (
            <>
              {r.spec && <div className="prose-chat rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800"><Markdown>{r.spec}</Markdown></div>}
              {r.adminNote && <Alert>{r.adminNote}</Alert>}
              {r.taskId && <Link className="btn-secondary" to={`/tasks/${r.taskId}`}>{t('appRequest.openTask')} →</Link>}
            </>
          )}
        </div>
      )}
    </div>
  );
}

export default function AppRequestsTab() {
  const { t } = useTranslation();
  const [requests, setRequests] = useState<AppRequest[] | null>(null);
  const [repos, setRepos] = useState<Repository[]>([]);
  const load = useCallback(() => {
    get<{ requests: AppRequest[] }>('/api/admin/app-requests').then((r) => setRequests(r.requests));
    get<{ repositories: Repository[] }>('/api/admin/repositories').then((r) => setRepos(r.repositories));
  }, []);
  useEffect(() => {
    load();
  }, [load]);
  if (!requests) return <Spinner />;
  return (
    <div className="space-y-3">
      <div className="flex justify-end"><button className="btn-ghost text-xs" onClick={load}>↻ {t('admin.requests.reload')}</button></div>
      {requests.length === 0 ? <div className="card text-sm text-slate-500">{t('admin.requests.empty')}</div> : requests.map((r) => <RequestCard key={r.id} r={r} repos={repos} onChange={load} />)}
    </div>
  );
}
