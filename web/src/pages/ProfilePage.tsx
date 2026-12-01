import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { patch, post } from '../lib/api';
import { useSession } from '../lib/session';
import { Alert, Field } from '../components/ui';
import { setLocale } from '../i18n';

const MEMBER_KEYS = ['submitted', 'review_started', 'changes_requested', 'approved', 'merged', 'closed', 'ci_failed'];
const ADMIN_KEYS = ['admin_new_submission', 'admin_pending_user'];

export default function ProfilePage() {
  const { t } = useTranslation();
  const { boot, reload } = useSession();
  const user = boot.user!;
  const [name, setName] = useState(user.name);
  const [prefs, setPrefs] = useState(user.notifyPrefs);
  const [pw, setPw] = useState({ currentPassword: '', newPassword: '' });
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setMsg(null);
    try {
      await fn();
      await reload();
      setMsg({ kind: 'success', text: ok });
    } catch (e) {
      setMsg({ kind: 'error', text: (e as Error).message });
    }
  };

  const keys = user.role === 'admin' ? [...MEMBER_KEYS, ...ADMIN_KEYS] : MEMBER_KEYS;

  return (
    <div className="mx-auto max-w-2xl space-y-6 px-4 py-8">
      <h1 className="text-2xl font-bold">{t('profile.title')}</h1>
      {msg && <Alert kind={msg.kind}>{msg.text}</Alert>}
      <div className="card space-y-4">
        <Field label={t('profile.name')}><input className="input" value={name} onChange={(e) => setName(e.target.value)} /></Field>
        <Field label={t('common.language')}>
          <select className="input" value={user.locale} onChange={(e) => run(async () => { setLocale(e.target.value as 'ja' | 'en'); await patch('/api/me', { locale: e.target.value }); }, t('common.saved'))}>
            <option value="ja">日本語</option>
            <option value="en">English</option>
          </select>
        </Field>
        <button className="btn-primary" onClick={() => run(() => patch('/api/me', { name }), t('common.saved'))}>{t('common.save')}</button>
      </div>

      <div className="card space-y-4">
        <h2 className="font-semibold">{t('profile.notifications')}</h2>
        {!boot.features?.slack ? (
          <p className="text-sm text-slate-500">{t('profile.notifySlackOff')}</p>
        ) : user.slackLinked ? (
          <div className="flex flex-wrap items-center gap-3">
            <span className="text-sm text-emerald-700 dark:text-emerald-400">✓ {t('profile.slackLinked')}</span>
            <button className="btn-secondary text-xs" onClick={() => run(() => post('/api/me/test-notification'), t('profile.testSent'))}>{t('profile.testNotify')}</button>
          </div>
        ) : (
          <div className="flex flex-wrap items-center gap-3">
            <span className="text-sm text-slate-500">{t('profile.slackNotLinked')}</span>
            <button className="btn-secondary text-xs" onClick={() => run(() => post('/api/me/slack-link'), t('profile.slackLinked'))}>{t('profile.linkSlack')}</button>
          </div>
        )}
        <div className="grid gap-2 sm:grid-cols-2">
          {keys.map((k) => (
            <label key={k} className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={prefs[k] ?? true} onChange={(e) => setPrefs({ ...prefs, [k]: e.target.checked })} />
              {t(`profile.prefs.${k}`)}
            </label>
          ))}
        </div>
        <button className="btn-primary" onClick={() => run(() => patch('/api/me', { notifyPrefs: prefs }), t('common.saved'))}>{t('common.save')}</button>
      </div>

      {user.hasPassword && (
        <div className="card space-y-4">
          <h2 className="font-semibold">{t('profile.password')}</h2>
          <Field label={t('profile.currentPassword')}><input className="input" type="password" value={pw.currentPassword} onChange={(e) => setPw({ ...pw, currentPassword: e.target.value })} /></Field>
          <Field label={t('profile.newPassword')}><input className="input" type="password" minLength={10} value={pw.newPassword} onChange={(e) => setPw({ ...pw, newPassword: e.target.value })} /></Field>
          <button className="btn-primary" disabled={pw.newPassword.length < 10} onClick={() => run(() => patch('/api/me', pw), t('common.saved'))}>{t('common.save')}</button>
        </div>
      )}
    </div>
  );
}
