import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { post } from '../../lib/api';
import { useSession } from '../../lib/session';
import { Alert, Field, Spinner } from '../../components/ui';
import { useSettings } from './useSettings';

export default function AiTab() {
  const { t } = useTranslation();
  const { reload } = useSession();
  const { data, save } = useSettings();
  const [form, setForm] = useState<Record<string, string | boolean>>({});
  const [apiKey, setApiKey] = useState('');
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
  const [testing, setTesting] = useState(false);

  useEffect(() => {
    if (data) {
      const s = data.settings;
      setForm({ claude_model: String(s.claude_model), claude_effort: String(s.claude_effort), claude_fallbacks: s.claude_fallbacks === '1', default_daily_token_limit: String(s.default_daily_token_limit), webcontainer_api_key: String(s.webcontainer_api_key ?? '') });
    }
  }, [data]);
  if (!data) return <Spinner />;

  const onSave = async () => {
    setMsg(null);
    try {
      await save({ ...form, ...(apiKey ? { anthropic_api_key: apiKey } : {}) });
      setApiKey('');
      await reload();
      setMsg({ kind: 'success', text: t('common.saved') });
    } catch (e) {
      setMsg({ kind: 'error', text: (e as Error).message });
    }
  };
  const test = async () => {
    setTesting(true);
    setMsg(null);
    try {
      const r = await post<{ ok: boolean; model?: string; error?: string }>('/api/admin/claude/test');
      setMsg(r.ok ? { kind: 'success', text: t('admin.ai.testOk', { model: r.model }) } : { kind: 'error', text: t('admin.ai.testFail', { error: r.error }) });
    } catch (e) {
      setMsg({ kind: 'error', text: t('admin.ai.testFail', { error: (e as Error).message }) });
    } finally {
      setTesting(false);
    }
  };

  const models = { ...data.models };
  if (form.claude_model && !models[String(form.claude_model)]) models[String(form.claude_model)] = String(form.claude_model);

  return (
    <div className="card max-w-2xl space-y-4">
      {msg && <Alert kind={msg.kind}>{msg.text}</Alert>}
      <Field label={`${t('admin.ai.apiKey')} (${data.settings.anthropic_api_key_set ? t('common.set') : t('common.notSet')})`} help={<>{t('admin.ai.apiKeyHelp')} {data.settings.anthropic_api_key_set && t('common.keepBlank')}</>}>
        <input className="input font-mono" type="password" autoComplete="off" placeholder="sk-ant-…" value={apiKey} onChange={(e) => setApiKey(e.target.value)} />
      </Field>
      <Field label={t('admin.ai.model')}>
        <select className="input" value={String(form.claude_model)} onChange={(e) => setForm({ ...form, claude_model: e.target.value })}>
          {Object.entries(models).map(([id, label]) => <option key={id} value={id}>{label} ({id})</option>)}
        </select>
      </Field>
      <Field label={t('admin.ai.effort')} help={t('admin.ai.effortHelp')}>
        <select className="input" value={String(form.claude_effort)} onChange={(e) => setForm({ ...form, claude_effort: e.target.value })}>
          {data.efforts.map((e) => <option key={e} value={e}>{e}</option>)}
        </select>
      </Field>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!form.claude_fallbacks} onChange={(e) => setForm({ ...form, claude_fallbacks: e.target.checked })} /> {t('admin.ai.fallbacks')}</label>
      <Field label={t('admin.ai.dailyLimit')}><input className="input" type="number" min={0} step={100000} value={String(form.default_daily_token_limit ?? '')} onChange={(e) => setForm({ ...form, default_daily_token_limit: e.target.value })} /></Field>
      <Field label={`${t('admin.ai.webcontainerKey')} (${t('common.optional')})`} help={t('admin.ai.webcontainerHelp')}>
        <input className="input font-mono" value={String(form.webcontainer_api_key ?? '')} onChange={(e) => setForm({ ...form, webcontainer_api_key: e.target.value })} />
      </Field>
      <div className="flex gap-2">
        <button className="btn-primary" onClick={onSave}>{t('common.save')}</button>
        <button className="btn-secondary" onClick={test} disabled={testing || !data.settings.anthropic_api_key_set}>{testing && <Spinner />} {t('admin.ai.test')}</button>
      </div>
    </div>
  );
}
