import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { get, post } from '../lib/api';
import { Alert, Spinner } from '../components/ui';
import AppRequestForm from '../components/AppRequestForm';

interface Repo { id: number; owner: string; name: string; description: string | null }

function Choice({ active, onClick, title, desc }: { active: boolean; onClick: () => void; title: string; desc?: string }) {
  return (
    <button onClick={onClick} className={`card text-left transition ${active ? 'border-brand-500 bg-brand-50 ring-2 ring-brand-500/30 dark:bg-slate-800' : 'hover:border-slate-400'}`}>
      <div className="font-medium">{title}</div>
      {desc && <div className="mt-1 text-sm text-slate-600 dark:text-slate-300">{desc}</div>}
    </button>
  );
}

export default function NewTaskPage() {
  const { t } = useTranslation();
  const nav = useNavigate();
  const [kind, setKind] = useState<'change' | 'new_app'>('change');
  const [mode, setMode] = useState<'auto' | 'chat'>('auto');
  const [repos, setRepos] = useState<Repo[] | null>(null);
  const [repoId, setRepoId] = useState<number | null>(null);
  const [request, setRequest] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    get<{ repositories: Repo[] }>('/api/repositories').then((r) => {
      setRepos(r.repositories);
      if (r.repositories.length === 1) setRepoId(r.repositories[0].id);
    });
  }, []);

  const start = async () => {
    if (!repoId || request.trim().length < 4) return;
    setBusy(true);
    setError(null);
    try {
      const r = await post<{ id: number }>('/api/tasks', { repositoryId: repoId, request, mode });
      nav(`/tasks/${r.id}`, { state: { autostart: mode === 'chat' } });
    } catch (e) {
      setError((e as Error).message);
      setBusy(false);
    }
  };

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <div className="mb-6 grid gap-2 sm:grid-cols-2">
        <Choice active={kind === 'change'} onClick={() => setKind('change')} title={`🛠 ${t('newTask.kindChange')}`} />
        <Choice active={kind === 'new_app'} onClick={() => setKind('new_app')} title={`✨ ${t('newTask.kindNewApp')}`} />
      </div>
      {kind === 'new_app' ? (
        <AppRequestForm />
      ) : !repos ? (
        <Spinner />
      ) : repos.length === 0 ? (
        <Alert>{t('newTask.noRepos')}</Alert>
      ) : (
        <div className="space-y-6">
          <section>
            <h2 className="label text-base">1. {t('newTask.repo')}</h2>
            <div className="grid gap-2 sm:grid-cols-2">
              {repos.map((r) => (
                <Choice key={r.id} active={repoId === r.id} onClick={() => setRepoId(r.id)} title={r.name} desc={[`${r.owner}/${r.name}`, r.description].filter(Boolean).join(' — ')} />
              ))}
            </div>
          </section>
          <section>
            <h2 className="label text-base">2. {t('newTask.request')}</h2>
            <textarea className="input min-h-[140px]" placeholder={t('newTask.placeholder')} value={request} onChange={(e) => setRequest(e.target.value)} />
            <p className="help">{t('newTask.hints')}</p>
            <div className="mt-3 flex flex-wrap gap-2">
              <span className="text-xs text-slate-500">{t('newTask.examples')}:</span>
              {['example1', 'example2', 'example3'].map((k) => (
                <button key={k} className="rounded-full border border-slate-300 px-3 py-1 text-xs hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-800" onClick={() => setRequest(t(`newTask.${k}`))}>{t(`newTask.${k}`)}</button>
              ))}
            </div>
          </section>
          <section>
            <h2 className="label text-base">3. {t('newTask.how')}</h2>
            <div className="grid gap-2 sm:grid-cols-2">
              <Choice active={mode === 'auto'} onClick={() => setMode('auto')} title={`📮 ${t('newTask.modeAuto')}`} desc={t('newTask.modeAutoDesc')} />
              <Choice active={mode === 'chat'} onClick={() => setMode('chat')} title={`💬 ${t('newTask.modeChat')}`} desc={t('newTask.modeChatDesc')} />
            </div>
          </section>
          {error && <Alert kind="error">{error}</Alert>}
          <button className="btn-primary px-6 py-2.5 text-base" disabled={!repoId || request.trim().length < 4 || busy} onClick={start}>
            {busy && <Spinner />} {mode === 'auto' ? t('newTask.startAuto') : t('newTask.start')} →
          </button>
        </div>
      )}
    </div>
  );
}
