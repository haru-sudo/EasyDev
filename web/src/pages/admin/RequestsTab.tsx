import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { get } from '../../lib/api';
import type { TaskSummary } from '../../lib/types';
import { ChecksBadge, Spinner, StatusBadge, timeAgo } from '../../components/ui';

export default function RequestsTab() {
  const { t, i18n } = useTranslation();
  const [tasks, setTasks] = useState<TaskSummary[] | null>(null);
  useEffect(() => {
    get<{ tasks: TaskSummary[] }>('/api/admin/tasks').then((r) => setTasks(r.tasks));
  }, []);
  if (!tasks) return <Spinner />;
  return (
    <div className="card overflow-x-auto p-0">
      <table className="w-full text-sm">
        <thead className="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800">
          <tr>
            <th className="px-3 py-2">{t('admin.tasks.status')}</th>
            <th className="px-3 py-2">{t('newTask.request')}</th>
            <th className="px-3 py-2">{t('admin.tasks.user')}</th>
            <th className="px-3 py-2">{t('admin.tasks.repo')}</th>
            <th className="px-3 py-2">{t('admin.tasks.updated')}</th>
            <th className="px-3 py-2">PR</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
          {tasks.map((task) => (
            <tr key={task.id}>
              <td className="px-3 py-2"><StatusBadge status={task.status} /> <ChecksBadge state={task.checksState} /></td>
              <td className="px-3 py-2"><Link className="hover:underline" to={`/tasks/${task.id}`}>{task.title}</Link></td>
              <td className="px-3 py-2">{task.userName}</td>
              <td className="px-3 py-2 text-xs">{task.repository}</td>
              <td className="px-3 py-2 text-xs">{timeAgo(task.updatedAt, i18n.language)}</td>
              <td className="px-3 py-2">{task.prUrl && <a className="text-brand-600 underline" href={task.prUrl} target="_blank" rel="noreferrer">#{task.prNumber}</a>}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
