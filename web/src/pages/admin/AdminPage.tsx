import { NavLink, Navigate, Route, Routes } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import OverviewTab from './OverviewTab';
import AiTab from './AiTab';
import LoginTab from './LoginTab';
import GithubTab from './GithubTab';
import SlackTab from './SlackTab';
import UsersTab from './UsersTab';
import RequestsTab from './RequestsTab';
import UsageTab from './UsageTab';
import AppRequestsTab from './AppRequestsTab';

const TABS = ['overview', 'requests', 'tasks', 'ai', 'login', 'github', 'slack', 'users', 'usage'] as const;

export default function AdminPage() {
  const { t } = useTranslation();
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="mb-4 text-2xl font-bold">{t('admin.title')}</h1>
      <nav className="mb-6 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800">
        {TABS.map((k) => (
          <NavLink key={k} to={`/admin/${k === 'overview' ? '' : k}`} end className={({ isActive }) => `whitespace-nowrap px-3 py-2 text-sm font-medium ${isActive ? 'border-b-2 border-brand-500 text-brand-600' : 'text-slate-500 hover:text-slate-800'}`}>
            {t(`admin.tabs.${k}`)}
          </NavLink>
        ))}
      </nav>
      <Routes>
        <Route index element={<OverviewTab />} />
        <Route path="ai" element={<AiTab />} />
        <Route path="login" element={<LoginTab />} />
        <Route path="github" element={<GithubTab />} />
        <Route path="repositories" element={<GithubTab />} />
        <Route path="slack" element={<SlackTab />} />
        <Route path="users" element={<UsersTab />} />
        <Route path="tasks" element={<RequestsTab />} />
        <Route path="requests" element={<AppRequestsTab />} />
        <Route path="usage" element={<UsageTab />} />
        <Route path="*" element={<Navigate to="/admin" replace />} />
      </Routes>
    </div>
  );
}
