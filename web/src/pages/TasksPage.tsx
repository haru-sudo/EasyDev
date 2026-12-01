import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { get } from '../lib/api';
import type { AppRequest, TaskSummary } from '../lib/types';
import { RequestStatus } from './RequestPage';
import { ChecksBadge, Spinner, StatusBadge, timeAgo } from '../components/ui';

export default function TasksPage() {
  const { t, i18n } = useTranslation();
  const [tasks, setTasks] = useState<TaskSummary[] | null>(null);
  const [requests, setRequests] = useState<AppRequest[]>([]);
  useEffect(() => {
    get<{ tasks: TaskSummary[] }>('/api/tasks').then((r) => setTasks(r.tasks));
    get<{ requests: AppRequest[] }>('/api/app-requests').then((r) => setRequests(r.requests)).catch(() => undefined);
  }, []);
  return (
    <div className="mx-auto max-w-4xl px-4 py-8">
      <div className="mb-6 flex items-center justify-between">
        <h1 className="text-2xl font-bold">{t('tasks.title')}</h1>
        <Link to="/tasks/new" className="btn-primary">＋ {t('nav.newTask')}</Link>
      </div>
      {requests.length > 0 && (
        <section className="mb-8">
          <h2 className="mb-2 text-sm font-semibold text-slate-500">{t('appRequest.mine')}</h2>
          <ul className="space-y-2">
            {requests.map((r) => (
              <li key={r.id}>
                <Link to={`/requests/${r.id}`} className="card flex items-center gap-3 py-3 transition hover:border-brand-500">
                  <span className="flex-1 font-medium">✨ {r.title}</span>
                  <RequestStatus r={r} />
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
      {!tasks ? (
        <Spinner />
      ) : tasks.length === 0 ? (
        <div className="card space-y-2 text-center text-slate-500">
          <p>{t('tasks.empty')}</p>
          <Link to="/guide" className="text-sm text-brand-600 underline">{t('tasks.guideLink')}</Link>
        </div>
      ) : (
        <ul className="space-y-3">
          {tasks.map((task) => (
            <li key={task.id}>
              <Link to={`/tasks/${task.id}`} className="card block transition hover:border-brand-500">
                <div className="flex flex-wrap items-center gap-2">
                  <StatusBadge status={task.status} />
                  <ChecksBadge state={task.checksState} />
                  {task.mode === 'auto' && <span className="text-xs text-slate-500">📮 {t('newTask.modeAuto')}</span>}
                  {task.kind === 'new_app' && <span className="text-xs text-slate-500">✨</span>}
                  <span className="ml-auto text-xs text-slate-500">{t('tasks.updated', { time: timeAgo(task.updatedAt, i18n.language) })}</span>
                </div>
                <div className="mt-2 font-medium">{task.title}</div>
                <div className="mt-1 text-xs text-slate-500">{(task.repository ?? '').split('/').pop()} · {t(`status.help.${task.status}`)}</div>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
