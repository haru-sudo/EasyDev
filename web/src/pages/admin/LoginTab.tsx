import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { del, get, post, put } from '../../lib/api';
import { useSession } from '../../lib/session';
import { Alert, Field, Spinner } from '../../components/ui';

interface Preset { label: string; restrictions: string[]; docs: string; kind: string }
interface Provider { id: number; type: string; name: string; clientId: string | null; clientSecretSet: boolean; config: Record<string, string>; enabled: boolean; sort: number; callbackUrl: string }
interface Data { presets: Record<string, Preset>; providers: Provider[] }

function ProviderCard({ p, preset, onChange }: { p: Provider; preset: Preset; onChange: (d: Data) => void }) {
  const { t } = useTranslation();
  const { reload } = useSession();
  const [form, setForm] = useState({ name: p.name, clientId: p.clientId ?? '', clientSecret: '', config: { ...p.config } });
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
  const [copied, setCopied] = useState(false);
  const fields = [...preset.restrictions, ...(p.type === 'oidc' ? ['discovery_url'] : []), 'allowed_email_domains'];

  const save = async (extra: Record<string, unknown> = {}) => {
    setMsg(null);
    try {
      const d = await put<Data>(`/api/admin/providers/${p.id}`, { ...form, ...extra });
      onChange(d);
      setForm((f) => ({ ...f, clientSecret: '' }));
      await reload();
      setMsg({ kind: 'success', text: t('common.saved') });
    } catch (e) {
      setMsg({ kind: 'error', text: (e as Error).message });
    }
  };

  return (
    <div className="card space-y-3">
      <div className="flex items-center gap-3">
        <h3 className="flex-1 font-semibold">{preset.label}</h3>
        <a href={preset.docs} target="_blank" rel="noreferrer" className="text-xs text-brand-600 underline">{t('admin.login.docs')} ↗</a>
        <label className="flex items-center gap-1.5 text-sm">
          <input type="checkbox" checked={p.enabled} onChange={(e) => save({ enabled: e.target.checked })} /> {t('admin.login.enable')}
        </label>
      </div>
      {msg && <Alert kind={msg.kind}>{msg.text}</Alert>}
      <Field label={t('admin.login.callback')}>
        <div className="flex gap-2">
          <input className="input font-mono text-xs" readOnly value={p.callbackUrl} />
          <button className="btn-secondary text-xs" onClick={() => { navigator.clipboard.writeText(p.callbackUrl); setCopied(true); }}>{copied ? t('common.copied') : t('common.copy')}</button>
        </div>
      </Field>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label={t('admin.login.displayName')}><input className="input" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
        <Field label={t('admin.login.clientId')}><input className="input font-mono text-xs" value={form.clientId} onChange={(e) => setForm({ ...form, clientId: e.target.value })} /></Field>
        <Field label={`${t('admin.login.clientSecret')} (${p.clientSecretSet ? t('common.set') : t('common.notSet')})`} help={p.clientSecretSet ? t('common.keepBlank') : undefined}>
          <input className="input font-mono text-xs" type="password" autoComplete="off" value={form.clientSecret} onChange={(e) => setForm({ ...form, clientSecret: e.target.value })} />
        </Field>
      </div>
      <div>
        <div className="label">{t('admin.login.restrictions')}</div>
        <div className="grid gap-3 sm:grid-cols-2">
          {fields.map((f) => (
            <Field key={f} label={t(`admin.login.${f}`)}>
              <input className="input" value={form.config[f] ?? ''} onChange={(e) => setForm({ ...form, config: { ...form.config, [f]: e.target.value } })} />
            </Field>
          ))}
        </div>
      </div>
      <div className="flex justify-between">
        <button className="btn-primary" onClick={() => save()}>{t('common.save')}</button>
        <button className="btn-ghost text-red-600" onClick={async () => { if (confirm(t('admin.login.confirmDelete'))) { onChange(await del<Data>(`/api/admin/providers/${p.id}`)); await reload(); } }}>{t('common.delete')}</button>
      </div>
    </div>
  );
}

export default function LoginTab() {
  const { t } = useTranslation();
  const [data, setData] = useState<Data | null>(null);
  const [type, setType] = useState('slack');
  useEffect(() => {
    get<Data>('/api/admin/providers').then(setData);
  }, []);
  if (!data) return <Spinner />;
  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-600 dark:text-slate-300">{t('admin.login.intro')}</p>
      <div className="flex gap-2">
        <select className="input max-w-xs" value={type} onChange={(e) => setType(e.target.value)}>
          {Object.entries(data.presets).map(([k, p]) => <option key={k} value={k}>{p.label}</option>)}
        </select>
        <button className="btn-primary" onClick={async () => setData(await post<Data>('/api/admin/providers', { type }))}>＋ {t('admin.login.add')}</button>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        {data.providers.map((p) => <ProviderCard key={p.id} p={p} preset={data.presets[p.type]} onChange={setData} />)}
      </div>
    </div>
  );
}
