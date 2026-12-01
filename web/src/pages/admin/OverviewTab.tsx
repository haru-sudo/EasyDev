import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { get } from '../../lib/api';
import { useSession } from '../../lib/session';
import { Alert, Field, Spinner } from '../../components/ui';
import { useSettings } from './useSettings';

export default function OverviewTab() {
  const { t } = useTranslation();
  const { boot, reload } = useSession();
  const { data, save } = useSettings();
  const [repoCount, setRepoCount] = useState<number | null>(null);
  const [providerCount, setProviderCount] = useState<number | null>(null);
  const [form, setForm] = useState<Record<string, string | boolean>>({});
  const [saved, setSaved] = useState(false);

  useEffect(() => {
    get<{ repositories: unknown[] }>('/api/admin/repositories').then((r) => setRepoCount(r.repositories.length));
    get<{ providers: { enabled: boolean }[] }>('/api/admin/providers').then((r) => setProviderCount(r.providers.filter((p) => p.enabled).length));
  }, []);
  useEffect(() => {
    if (data) {
      const s = data.settings;
      setForm({ site_name: String(s.site_name ?? ''), default_locale: String(s.default_locale ?? 'ja'), auto_approve_users: s.auto_approve_users === '1', allowed_email_domains: String(s.allowed_email_domains ?? ''), source_url: String(s.source_url ?? '') });
    }
  }, [data]);
  if (!data) return <Spinner />;

  const steps = [
    { done: !!data.settings.anthropic_api_key_set, label: t('admin.overview.step1'), to: '/admin/ai' },
    { done: !!data.settings.github_private_key_set && (repoCount ?? 0) > 0, label: t('admin.overview.step2'), to: '/admin/github' },
    { done: (providerCount ?? 0) > 0, label: t('admin.overview.step3'), to: '/admin/login' },
    { done: !!data.settings.slack_bot_token_set, label: t('admin.overview.step4'), to: '/admin/slack' },
  ];

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <div className="card">
        <p className="mb-4 text-sm text-slate-600 dark:text-slate-300">{t('admin.overview.intro')}</p>
        <ol className="space-y-2">
          {steps.map((s, i) => (
            <li key={i}>
              <Link to={s.to} className="flex items-center gap-3 rounded-lg border border-slate-200 p-3 hover:border-brand-500 dark:border-slate-700">
                <span className={`flex h-7 w-7 items-center justify-center rounded-full text-sm font-bold ${s.done ? 'bg-emerald-500 text-white' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-200'}`}>{s.done ? '✓' : i + 1}</span>
                <span className="flex-1 text-sm">{s.label}</span>
                <span className={`text-xs ${s.done ? 'text-emerald-600' : 'text-slate-400'}`}>{s.done ? t('admin.overview.done') : t('admin.overview.todo')}</span>
              </Link>
            </li>
          ))}
        </ol>
      </div>
      <div className="card space-y-4">
        <h2 className="font-semibold">{t('admin.overview.general')}</h2>
        {saved && <Alert kind="success">{t('common.saved')}</Alert>}
        <Field label={t('admin.overview.siteName')}><input className="input" value={String(form.site_name ?? '')} onChange={(e) => setForm({ ...form, site_name: e.target.value })} /></Field>
        <Field label={t('admin.overview.defaultLocale')}>
          <select className="input" value={String(form.default_locale)} onChange={(e) => setForm({ ...form, default_locale: e.target.value })}>
            <option value="ja">日本語</option>
            <option value="en">English</option>
          </select>
        </Field>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!form.auto_approve_users} onChange={(e) => setForm({ ...form, auto_approve_users: e.target.checked })} /> {t('admin.overview.autoApprove')}</label>
        <Field label={t('admin.overview.allowedDomains')}><input className="input" value={String(form.allowed_email_domains ?? '')} onChange={(e) => setForm({ ...form, allowed_email_domains: e.target.value })} placeholder="example.com" /></Field>
        <Field label={t('admin.overview.sourceUrl')} help={t('admin.overview.sourceUrlHelp')}><input className="input" value={String(form.source_url ?? '')} onChange={(e) => setForm({ ...form, source_url: e.target.value })} /></Field>
        <button className="btn-primary" onClick={async () => { await save(form); setSaved(true); await reload(); }}>{t('common.save')}</button>
        <p className="help">{boot.siteName}</p>
      </div>
    </div>
  );
}
