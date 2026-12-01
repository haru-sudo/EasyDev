import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { del, get, patch, post } from '../../lib/api';
import type { Repository } from '../../lib/types';
import { Alert, Field, Spinner } from '../../components/ui';
import { useSettings } from './useSettings';

interface Installations {
  configured: boolean;
  slug?: string | null;
  installUrl?: string | null;
  installations: { id: number; account: string; repositories: { owner: string; name: string; private: boolean; description: string | null; registered: boolean }[] }[];
}

function RepoEditor({ repo, onChange }: { repo: Repository; onChange: (r: Repository[]) => void }) {
  const { t } = useTranslation();
  const [form, setForm] = useState({ ...repo, protectedText: repo.protectedPaths.join('\n') });
  const [saved, setSaved] = useState(false);
  const [syncing, setSyncing] = useState(false);
  const [syncError, setSyncError] = useState<string | null>(null);
  // Re-read the description from GitHub and save it right away (other unsaved edits in the form are kept).
  const syncDescription = async () => {
    setSyncing(true);
    setSyncError(null);
    try {
      const r = await post<{ repositories: Repository[] }>(`/api/admin/repositories/${repo.id}/sync-description`, {});
      const fresh = r.repositories.find((x) => x.id === repo.id);
      if (fresh) setForm((f) => ({ ...f, description: fresh.description }));
      onChange(r.repositories);
      setSaved(true);
    } catch (e) {
      setSyncError(e instanceof Error ? e.message : String(e));
    } finally {
      setSyncing(false);
    }
  };
  const save = async () => {
    const r = await patch<{ repositories: Repository[] }>(`/api/admin/repositories/${repo.id}`, {
      baseBranch: form.baseBranch,
      description: form.description ?? '',
      guidance: form.guidance ?? '',
      previewConfig: form.previewConfig ?? '',
      protectedPaths: form.protectedText.split('\n').map((s) => s.trim()).filter(Boolean),
      enabled: form.enabled,
    });
    onChange(r.repositories);
    setSaved(true);
  };
  return (
    <details className="card">
      <summary className="flex cursor-pointer items-center gap-2 font-medium">
        <span className="flex-1">{repo.owner}/{repo.name}</span>
        <span className={`text-xs ${repo.enabled ? 'text-emerald-600' : 'text-slate-400'}`}>{repo.enabled ? t('common.enabled') : t('common.disabled')}</span>
      </summary>
      <div className="mt-4 space-y-3">
        {saved && <Alert kind="success">{t('common.saved')}</Alert>}
        {syncError && <Alert kind="error">{syncError}</Alert>}
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t('admin.github.baseBranch')}><input className="input" value={form.baseBranch} onChange={(e) => setForm({ ...form, baseBranch: e.target.value })} /></Field>
          <label className="flex items-center gap-2 pt-6 text-sm"><input type="checkbox" checked={form.enabled} onChange={(e) => setForm({ ...form, enabled: e.target.checked })} /> {t('admin.github.enabledRepo')}</label>
        </div>
        <Field label={t('admin.github.description')}>
          <div className="flex gap-2">
            <input className="input flex-1" value={form.description ?? ''} onChange={(e) => setForm({ ...form, description: e.target.value })} />
            <button type="button" className="btn-secondary shrink-0" disabled={syncing} onClick={syncDescription}>{syncing ? <Spinner /> : t('admin.github.syncDescription')}</button>
          </div>
        </Field>
        <Field label={t('admin.github.guidance')}><textarea className="input min-h-[90px]" value={form.guidance ?? ''} onChange={(e) => setForm({ ...form, guidance: e.target.value })} /></Field>
        <Field label={t('admin.github.protected')}><textarea className="input min-h-[90px] font-mono text-xs" value={form.protectedText} onChange={(e) => setForm({ ...form, protectedText: e.target.value })} /></Field>
        <Field label={t('admin.github.previewConfig')} help={t('admin.github.previewHelp')}>
          <textarea className="input min-h-[120px] font-mono text-xs" placeholder={'setup: npm ci\npreview:\n  type: web\n  command: npm run dev\n  env:\n    DEMO_MODE: "1"'} value={form.previewConfig ?? ''} onChange={(e) => setForm({ ...form, previewConfig: e.target.value })} />
        </Field>
        <div className="flex justify-between">
          <button className="btn-primary" onClick={save}>{t('common.save')}</button>
          <button className="btn-ghost text-red-600" onClick={async () => onChange((await del<{ repositories: Repository[] }>(`/api/admin/repositories/${repo.id}`)).repositories)}>{t('admin.github.remove')}</button>
        </div>
      </div>
    </details>
  );
}

export default function GithubTab() {
  const { t } = useTranslation();
  const { data: settings, save, reload } = useSettings();
  const [inst, setInst] = useState<Installations | null>(null);
  const [repos, setRepos] = useState<Repository[] | null>(null);
  const [org, setOrg] = useState('');
  const [manual, setManual] = useState({ github_app_id: '', github_private_key: '', github_webhook_secret: '' });
  const [error, setError] = useState<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const [manifest, setManifest] = useState<{ url: string; manifest: unknown } | null>(null);
  const params = new URLSearchParams(window.location.search);

  const loadInst = () => get<Installations>('/api/admin/github/installations').then(setInst).catch((e) => setError(e.message));
  useEffect(() => {
    loadInst();
    get<{ repositories: Repository[] }>('/api/admin/repositories').then((r) => setRepos(r.repositories));
  }, []);
  useEffect(() => {
    if (manifest) formRef.current?.submit();
  }, [manifest]);

  const create = async () => setManifest(await post<{ url: string; manifest: unknown }>('/api/admin/github/manifest', { org }));
  const register = async (installationId: number, owner: string, name: string) => {
    const r = await post<{ repositories: Repository[] }>('/api/admin/repositories', { installationId, owner, name });
    setRepos(r.repositories);
    loadInst();
  };

  if (!settings) return <Spinner />;
  const configured = inst?.configured;

  return (
    <div className="space-y-6">
      <p className="text-sm text-slate-600 dark:text-slate-300">{t('admin.github.intro')}</p>
      {params.get('error') && <Alert kind="error">GitHub: {params.get('error')}</Alert>}
      {error && <Alert kind="error">{error}</Alert>}
      <div className="card space-y-3">
        {configured ? (
          <>
            <Alert kind="success">{t('admin.github.created', { slug: inst?.slug || settings.settings.github_app_id || 'EasyDev' })}</Alert>
            {inst?.installUrl && <a className="btn-secondary" href={inst.installUrl} target="_blank" rel="noreferrer">{t('admin.github.install')} ↗</a>}
            <Field label={t('admin.github.webhook')}><input className="input font-mono text-xs" readOnly value={settings.urls.webhook} /></Field>
          </>
        ) : (
          <>
            <Field label={t('admin.github.org')}><input className="input max-w-sm" value={org} onChange={(e) => setOrg(e.target.value)} /></Field>
            <button className="btn-primary" onClick={create}>{t('admin.github.create')}</button>
            {manifest && (
              <form ref={formRef} method="post" action={manifest.url} className="hidden">
                <input type="hidden" name="manifest" value={JSON.stringify(manifest.manifest)} />
              </form>
            )}
          </>
        )}
        <details>
          <summary className="cursor-pointer text-xs text-slate-500">{t('admin.github.manual')}</summary>
          <div className="mt-3 space-y-3">
            <Field label={t('admin.github.appId')}><input className="input" value={manual.github_app_id} onChange={(e) => setManual({ ...manual, github_app_id: e.target.value })} /></Field>
            <Field label={t('admin.github.privateKey')}><textarea className="input font-mono text-xs" value={manual.github_private_key} onChange={(e) => setManual({ ...manual, github_private_key: e.target.value })} /></Field>
            <Field label={t('admin.github.webhookSecret')}><input className="input" type="password" value={manual.github_webhook_secret} onChange={(e) => setManual({ ...manual, github_webhook_secret: e.target.value })} /></Field>
            <button className="btn-secondary" onClick={async () => { await save(manual); await reload(); loadInst(); }}>{t('common.save')}</button>
          </div>
        </details>
      </div>

      {configured && (
        <div className="card">
          <h2 className="mb-3 font-semibold">{t('admin.github.installations')}</h2>
          {!inst ? <Spinner /> : inst.installations.length === 0 ? <p className="text-sm text-slate-500">{t('admin.github.noInstallations')}</p> : (
            <ul className="divide-y divide-slate-100 dark:divide-slate-800">
              {inst.installations.flatMap((i) => i.repositories.map((r) => (
                <li key={`${r.owner}/${r.name}`} className="flex items-center gap-3 py-2 text-sm">
                  <span className="flex-1">{r.owner}/{r.name} {r.private && <span className="text-xs text-slate-400">🔒</span>}</span>
                  {r.registered ? <span className="text-xs text-emerald-600">{t('admin.github.registered')}</span> : <button className="btn-secondary py-1 text-xs" onClick={() => register(i.id, r.owner, r.name)}>{t('admin.github.register')}</button>}
                </li>
              )))}
            </ul>
          )}
        </div>
      )}

      <div className="space-y-3">
        <h2 className="font-semibold">{t('admin.github.repos')}</h2>
        {repos?.map((r) => <RepoEditor key={r.id} repo={r} onChange={setRepos} />)}
      </div>
    </div>
  );
}
