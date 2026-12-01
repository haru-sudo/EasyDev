import { useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import Markdown from 'react-markdown';
import { useTranslation } from 'react-i18next';
import { get } from '../lib/api';
import type { AppRequest } from '../lib/types';
import { Alert, Spinner, StatusBadge } from '../components/ui';

export function RequestStatus({ r }: { r: AppRequest }) {
  const { t } = useTranslation();
  if (r.task) return <StatusBadge status={r.task.status} />;
  const cls = r.status === 'rejected' ? 'bg-slate-200 text-slate-600' : 'bg-amber-100 text-amber-800';
  return <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${cls}`}>{t(`appRequest.status.${r.status}`)}</span>;
}

export default function RequestPage() {
  const { id } = useParams();
  const { t } = useTranslation();
  const location = useLocation();
  const [r, setR] = useState<AppRequest | null>(null);
  useEffect(() => {
    get<{ request: AppRequest }>(`/api/app-requests/${id}`).then((x) => setR(x.request));
  }, [id]);
  if (!r) return <div className="p-8"><Spinner /></div>;
  const d = r.details;
  return (
    <div className="mx-auto max-w-3xl space-y-4 px-4 py-8">
      {(location.state as { sent?: boolean } | null)?.sent && <Alert kind="success">{t('appRequest.sent')}</Alert>}
      <div className="flex items-center gap-3">
        <h1 className="flex-1 text-2xl font-bold">✨ {r.title}</h1>
        <RequestStatus r={r} />
      </div>
      {r.taskId && <Link className="btn-primary" to={`/tasks/${r.taskId}`}>{t('appRequest.openTask')} →</Link>}
      {r.adminNote && <Alert>{t('appRequest.adminNote')}: {r.adminNote}</Alert>}
      <div className="card space-y-3 text-sm">
        {(['purpose', 'users', 'features', 'notes'] as const).map((k) => d[k] ? (
          <div key={k}><div className="label">{t(`appRequest.${k}`)}</div><p className="whitespace-pre-wrap">{d[k]}</p></div>
        ) : null)}
        {d.platform && <div><div className="label">{t('appRequest.platform')}</div><p>{t(`appRequest.platforms.${d.platform}`)}</p></div>}
      </div>
      <div className="card">
        <div className="label">{t('appRequest.spec')}</div>
        {r.spec ? <div className="prose-chat text-sm"><Markdown>{r.spec}</Markdown></div> : <p className="text-sm text-slate-500">{t('appRequest.noSpec')}</p>}
      </div>
    </div>
  );
}
