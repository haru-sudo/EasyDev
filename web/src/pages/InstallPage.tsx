import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { post } from '../lib/api';
import { useSession } from '../lib/session';
import { Alert, Field, Spinner } from '../components/ui';
import { LocaleSwitch } from '../components/Layout';

export default function InstallPage() {
  const { t, i18n } = useTranslation();
  const { boot, reload } = useSession();
  const [form, setForm] = useState({ siteName: 'EasyDev', adminName: '', adminEmail: '', adminPassword: '', baseUrl: '' });
  const [db, setDb] = useState({ driver: 'sqlite', path: '', host: 'localhost', port: '3306', database: '', user: '', password: '' });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const reqs = boot.requirements ?? {};
  const required = ['php', 'curl', 'openssl', 'sodium', 'mbstring', 'storage_writable'];
  const ok = required.every((k) => reqs[k]) && (reqs.pdo_sqlite || reqs.pdo_mysql);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await post('/api/install', { ...form, locale: i18n.language, db: { ...db, port: Number(db.port) } });
      await reload();
    } catch (err) {
      setError((err as Error).message);
    } finally {
      setBusy(false);
    }
  };
  const f = (k: keyof typeof form) => ({ value: form[k], onChange: (e: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [k]: e.target.value }) });
  const d = (k: keyof typeof db) => ({ value: db[k], onChange: (e: React.ChangeEvent<HTMLInputElement>) => setDb({ ...db, [k]: e.target.value }) });

  return (
    <div className="mx-auto max-w-xl px-4 py-10">
      <div className="mb-6 flex items-center justify-between">
        <h1 className="text-2xl font-bold">{t('install.title')}</h1>
        <LocaleSwitch />
      </div>
      <p className="mb-6 text-slate-600 dark:text-slate-300">{t('install.intro')}</p>
      <div className="card mb-6">
        <h2 className="mb-2 font-semibold">{t('install.requirements')}</h2>
        <ul className="grid grid-cols-2 gap-1 text-sm">
          {Object.entries(reqs).map(([k, v]) => (
            <li key={k} className={v ? 'text-emerald-700 dark:text-emerald-400' : required.includes(k) ? 'text-red-600' : 'text-slate-400'}>
              {v ? '✓' : '✕'} {k}
            </li>
          ))}
        </ul>
      </div>
      <form onSubmit={submit} className="card space-y-4">
        <Field label={t('install.siteName')}><input className="input" {...f('siteName')} /></Field>
        <Field label={t('install.adminName')}><input className="input" required {...f('adminName')} /></Field>
        <Field label={t('install.adminEmail')}><input className="input" type="email" required {...f('adminEmail')} /></Field>
        <Field label={t('install.adminPassword')}><input className="input" type="password" minLength={10} required {...f('adminPassword')} /></Field>
        <fieldset>
          <legend className="label">{t('install.db')}</legend>
          <div className="flex gap-4 text-sm">
            <label className="flex items-center gap-1.5"><input type="radio" checked={db.driver === 'sqlite'} onChange={() => setDb({ ...db, driver: 'sqlite' })} /> {t('install.sqlite')}</label>
            <label className="flex items-center gap-1.5"><input type="radio" checked={db.driver === 'mysql'} onChange={() => setDb({ ...db, driver: 'mysql' })} /> {t('install.mysql')}</label>
          </div>
        </fieldset>
        {db.driver === 'sqlite' ? (
          <Field label={t('install.sqlitePath')} help={boot.defaultSqlitePath}><input className="input" placeholder={boot.defaultSqlitePath} {...d('path')} /></Field>
        ) : (
          <div className="grid grid-cols-2 gap-3">
            <Field label={t('install.host')}><input className="input" {...d('host')} /></Field>
            <Field label={t('install.port')}><input className="input" {...d('port')} /></Field>
            <Field label={t('install.database')}><input className="input" {...d('database')} /></Field>
            <Field label={t('install.user')}><input className="input" {...d('user')} /></Field>
            <Field label={t('login.password')}><input className="input" type="password" {...d('password')} /></Field>
          </div>
        )}
        <Field label={t('install.baseUrl')}><input className="input" placeholder={window.location.origin} {...f('baseUrl')} /></Field>
        {error && <Alert kind="error">{error}</Alert>}
        <button className="btn-primary w-full" disabled={busy || !ok}>{busy && <Spinner />} {t('install.submit')}</button>
      </form>
    </div>
  );
}
