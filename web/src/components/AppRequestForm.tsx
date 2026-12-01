import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { post } from '../lib/api';
import { Alert, Field, Spinner } from './ui';

export default function AppRequestForm() {
  const { t } = useTranslation();
  const nav = useNavigate();
  const [f, setF] = useState({ title: '', purpose: '', users: '', features: '', platform: 'other', notes: '' });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const bind = (k: keyof typeof f) => ({ value: f[k], onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) => setF({ ...f, [k]: e.target.value }) });

  const submit = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await post<{ id: number }>('/api/app-requests', f);
      nav(`/requests/${r.id}`, { state: { sent: true } });
    } catch (e) {
      setError((e as Error).message);
      setBusy(false);
    }
  };

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">{t('appRequest.title')}</h1>
      <p className="text-sm text-slate-600 dark:text-slate-300">{t('appRequest.intro')}</p>
      <div className="card space-y-4">
        <Field label={t('appRequest.name')}><input className="input" placeholder={t('appRequest.namePlaceholder')} {...bind('title')} /></Field>
        <Field label={t('appRequest.purpose')}><textarea className="input min-h-[90px]" placeholder={t('appRequest.purposePlaceholder')} {...bind('purpose')} /></Field>
        <Field label={t('appRequest.users')}><textarea className="input min-h-[60px]" placeholder={t('appRequest.usersPlaceholder')} {...bind('users')} /></Field>
        <Field label={t('appRequest.features')}><textarea className="input min-h-[120px]" placeholder={t('appRequest.featuresPlaceholder')} {...bind('features')} /></Field>
        <Field label={t('appRequest.platform')}>
          <select className="input" {...bind('platform')}>
            {(['web', 'slack-bot', 'other'] as const).map((p) => <option key={p} value={p}>{t(`appRequest.platforms.${p}`)}</option>)}
          </select>
        </Field>
        <Field label={`${t('appRequest.notes')} (${t('common.optional')})`}><textarea className="input min-h-[60px]" {...bind('notes')} /></Field>
        {error && <Alert kind="error">{error}</Alert>}
        <button className="btn-primary" disabled={busy || !f.title.trim() || f.purpose.trim().length < 4} onClick={submit}>{busy && <Spinner />} {t('appRequest.submit')}</button>
      </div>
    </div>
  );
}
