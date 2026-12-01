import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { get, post } from '../../lib/api';
import { useSession } from '../../lib/session';
import { Alert, Field, Spinner } from '../../components/ui';
import { useSettings } from './useSettings';

export default function SlackTab() {
  const { t } = useTranslation();
  const { reload } = useSession();
  const { data, save } = useSettings();
  const [manifest, setManifest] = useState<string | null>(null);
  const [token, setToken] = useState('');
  const [secret, setSecret] = useState('');
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    get<{ yaml: string }>('/api/admin/slack/manifest').then((r) => setManifest(r.yaml));
  }, []);
  if (!data) return <Spinner />;

  const onSave = async () => {
    await save({ ...(token ? { slack_bot_token: token } : {}), ...(secret ? { slack_signing_secret: secret } : {}) });
    setToken('');
    setSecret('');
    await reload();
    setMsg({ kind: 'success', text: t('common.saved') });
  };
  const test = async () => {
    setMsg(null);
    try {
      const r = await post<{ ok: boolean; team?: string; error?: string }>('/api/admin/slack/test');
      setMsg(r.ok ? { kind: 'success', text: t('admin.slack.testOk', { team: r.team ?? '' }) } : { kind: 'error', text: t('admin.slack.testFail', { error: r.error }) });
    } catch (e) {
      setMsg({ kind: 'error', text: t('admin.slack.testFail', { error: (e as Error).message }) });
    }
  };

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <div className="card space-y-3">
        <p className="text-sm text-slate-600 dark:text-slate-300">{t('admin.slack.intro')}</p>
        <ol className="list-decimal space-y-1 pl-5 text-sm">
          <li>{t('admin.slack.step1')}</li>
          <li>{t('admin.slack.step2')}</li>
          <li>{t('admin.slack.step3')}</li>
        </ol>
        <div className="flex items-center justify-between">
          <span className="label mb-0">{t('admin.slack.manifest')}</span>
          <button className="btn-secondary py-1 text-xs" onClick={() => { navigator.clipboard.writeText(manifest ?? ''); setCopied(true); }}>{copied ? t('common.copied') : t('common.copy')}</button>
        </div>
        <pre className="max-h-96 overflow-auto rounded-lg bg-slate-900 p-3 text-xs text-slate-100">{manifest ?? '…'}</pre>
      </div>
      <div className="card space-y-4">
        {msg && <Alert kind={msg.kind}>{msg.text}</Alert>}
        <Field label={`${t('admin.slack.botToken')} (${data.settings.slack_bot_token_set ? t('common.set') : t('common.notSet')})`} help={data.settings.slack_bot_token_set ? t('common.keepBlank') : undefined}>
          <input className="input font-mono" type="password" autoComplete="off" placeholder="xoxb-…" value={token} onChange={(e) => setToken(e.target.value)} />
        </Field>
        <Field label={`${t('admin.slack.signingSecret')} (${t('common.optional')})`}>
          <input className="input font-mono" type="password" autoComplete="off" value={secret} onChange={(e) => setSecret(e.target.value)} />
        </Field>
        <div className="flex gap-2">
          <button className="btn-primary" onClick={onSave}>{t('common.save')}</button>
          <button className="btn-secondary" onClick={test} disabled={!data.settings.slack_bot_token_set}>{t('admin.slack.test')}</button>
        </div>
      </div>
    </div>
  );
}
