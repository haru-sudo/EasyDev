import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ApiError, post, url } from '../lib/api';
import { useSession } from '../lib/session';
import { Alert, Field, Spinner } from '../components/ui';
import { LocaleSwitch } from '../components/Layout';

const ICONS: Record<string, string> = { slack: '💬', google: 'G', microsoft: '▦', discord: '🎮', github: '🐙', line: 'L', oidc: '🔑' };

export default function LoginPage() {
  const { t } = useTranslation();
  const { boot, reload } = useSession();
  const providers = boot.providers ?? [];
  const [showPassword, setShowPassword] = useState(providers.length === 0);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(boot.loginError ? t(`login.errors.${boot.loginError}`, { defaultValue: t('login.errors.failed') }) : null);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await post('/api/auth/password', { email, password });
      await reload();
    } catch (err) {
      const code = err instanceof ApiError ? err.code : 'failed';
      setError(t(`login.errors.${code}`, { defaultValue: (err as Error).message }));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center px-4">
      <div className="w-full max-w-sm">
        <div className="mb-2 flex justify-end"><LocaleSwitch /></div>
        <div className="card">
          <h1 className="text-center text-2xl font-bold text-brand-600">{boot.siteName}</h1>
          <p className="mb-6 mt-1 text-center text-sm text-slate-500">{t('login.subtitle')}</p>
          {error && <div className="mb-4"><Alert kind="error">{error}</Alert></div>}
          <div className="space-y-2">
            {providers.map((p) => (
              <a key={p.id} href={url(`/auth/${p.id}/start`)} className="btn-secondary w-full py-2.5">
                <span className="w-5 text-center">{ICONS[p.type] ?? '🔑'}</span> {t('login.with', { name: p.name })}
              </a>
            ))}
          </div>
          {providers.length === 0 && <p className="mb-4 text-sm text-slate-500">{t('login.noProviders')}</p>}
          {providers.length > 0 && !showPassword && (
            <button className="mt-4 w-full text-center text-xs text-slate-500 underline" onClick={() => setShowPassword(true)}>{t('login.adminLogin')}</button>
          )}
          {showPassword && (
            <form onSubmit={submit} className="mt-4 space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
              <Field label={t('login.email')}><input className="input" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required /></Field>
              <Field label={t('login.password')}><input className="input" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required /></Field>
              <button className="btn-primary w-full" disabled={busy}>{busy && <Spinner />}{t('login.submit')}</button>
            </form>
          )}
        </div>
      </div>
    </div>
  );
}
