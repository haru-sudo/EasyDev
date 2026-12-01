import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { post } from '../lib/api';
import type { TaskAgent } from '../agent/TaskAgent';
import type { TaskSummary } from '../lib/types';
import { Alert, Field, Modal, Spinner } from './ui';

function readAsDataUrl(file: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const r = new FileReader();
    r.onload = () => resolve(String(r.result));
    r.onerror = reject;
    r.readAsDataURL(file);
  });
}

export default function SubmitModal({ agent, onClose, onDone }: { agent: TaskAgent; onClose: () => void; onDone: (t: TaskSummary) => void }) {
  const { t } = useTranslation();
  const isUpdate = !!agent.detail.task.prNumber;
  const changes = agent.ws.changes();
  const [image, setImage] = useState<string | null>(null);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const onPaste = async (e: ClipboardEvent) => {
      const item = [...(e.clipboardData?.items ?? [])].find((i) => i.type.startsWith('image/'));
      const f = item?.getAsFile();
      if (f) setImage(await readAsDataUrl(f));
    };
    window.addEventListener('paste', onPaste);
    return () => window.removeEventListener('paste', onPaste);
  }, []);

  const submit = async () => {
    setBusy(true);
    setError(null);
    try {
      await agent.saveFiles();
      let screenshotUrl = '';
      if (image) {
        const m = await post<{ url: string }>(`/api/tasks/${agent.taskId}/media`, { dataUrl: image });
        screenshotUrl = m.url;
      }
      const r = await post<{ task: TaskSummary }>(`/api/tasks/${agent.taskId}/submit`, { diff: agent.ws.unifiedDiff(), screenshotUrl, note });
      onDone(r.task);
    } catch (e) {
      setError((e as Error).message);
      setBusy(false);
    }
  };

  return (
    <Modal title={isUpdate ? t('task.resubmit') : t('submit.title')} onClose={onClose}>
      <div className="space-y-4">
        <Alert>{t('submit.intro')}</Alert>
        <div>
          <div className="label">{t('submit.files')}</div>
          <ul className="max-h-40 overflow-y-auto rounded-sm border border-slate-200 p-2 font-mono text-xs dark:border-slate-700">
            {changes.map((c) => <li key={c.path}>{c.kind === 'added' ? '+' : c.kind === 'deleted' ? '−' : '~'} {c.path}</li>)}
          </ul>
        </div>
        {isUpdate && (
          <Field label={t('submit.note')}><input className="input" value={note} onChange={(e) => setNote(e.target.value)} maxLength={200} /></Field>
        )}
        {!isUpdate && (
          <div>
            <div className="label">{t('submit.screenshot')} <span className="text-xs font-normal text-slate-500">({t('common.optional')})</span></div>
            <p className="help mb-2">{t('submit.screenshotHelp')}</p>
            {image ? (
              <div className="relative">
                <img src={image} alt="" className="max-h-56 rounded-sm border border-slate-200" />
                <button className="btn-secondary absolute right-2 top-2 px-2 py-0.5 text-xs" onClick={() => setImage(null)}>✕</button>
              </div>
            ) : (
              <label className="btn-secondary cursor-pointer">
                {t('submit.choose')}
                <input type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={async (e) => e.target.files?.[0] && setImage(await readAsDataUrl(e.target.files[0]))} />
              </label>
            )}
          </div>
        )}
        {error && <Alert kind="error">{error}</Alert>}
        <div className="flex justify-end gap-2">
          <button className="btn-secondary" onClick={onClose} disabled={busy}>{t('common.cancel')}</button>
          <button className="btn-primary" onClick={submit} disabled={busy || changes.length === 0}>
            {busy ? <><Spinner /> {t('submit.submitting')}</> : isUpdate ? t('task.resubmit') : t('submit.confirm')}
          </button>
        </div>
      </div>
    </Modal>
  );
}
