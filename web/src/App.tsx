import { lazy, Suspense, useCallback, useEffect, useState } from 'react';
import { BrowserRouter, HashRouter, Navigate, Route, Routes } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { BASE, get, setCsrf } from './lib/api';
import { Session } from './lib/session';
import type { Bootstrap } from './lib/types';
import { setLocale } from './i18n';
import { setSandboxApiKey } from './sandbox/webcontainer';
import { Spinner } from './components/ui';
import Layout from './components/Layout';
import Footer from './components/Footer';
import InstallPage from './pages/InstallPage';
import LoginPage from './pages/LoginPage';
import PendingPage from './pages/PendingPage';
import TasksPage from './pages/TasksPage';
import NewTaskPage from './pages/NewTaskPage';
import TaskPage from './pages/TaskPage';
import ProfilePage from './pages/ProfilePage';
import RequestPage from './pages/RequestPage';
import GuidePage from './pages/GuidePage';
import AdminPage from './pages/admin/AdminPage';

const IS_DEMO = import.meta.env.MODE === 'demo';
// The demo is static (GitHub Pages), so it uses #/ URLs that work without server rewrites.
const Router = IS_DEMO ? HashRouter : BrowserRouter;
const DemoBanner = IS_DEMO ? lazy(() => import('./demo/DemoBanner')) : null;

export default function App() {
  const [boot, setBoot] = useState<Bootstrap | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { t } = useTranslation();

  const reload = useCallback(async () => {
    try {
      const b = await get<Bootstrap>('/api/bootstrap');
      setCsrf(b.csrf);
      setSandboxApiKey(b.webcontainerApiKey);
      if (b.user?.locale) setLocale(b.user.locale);
      document.title = b.siteName ?? 'EasyDev';
      setBoot(b);
    } catch (e) {
      setError((e as Error).message);
    }
  }, []);

  useEffect(() => {
    reload();
  }, [reload]);

  if (error) return <div className="p-8 text-red-600">{t('common.error')}: {error}</div>;
  if (!boot) {
    return (
      <div className="flex h-screen items-center justify-center text-slate-500">
        <Spinner className="h-6 w-6" />
      </div>
    );
  }

  return (
    <Session.Provider value={{ boot, reload }}>
      {DemoBanner && <Suspense fallback={null}><DemoBanner /></Suspense>}
      <Router basename={IS_DEMO ? undefined : BASE || '/'}>
        {!boot.installed ? (
          <Routes>
            <Route path="*" element={<><InstallPage /><Footer /></>} />
          </Routes>
        ) : !boot.user ? (
          <Routes>
            <Route path="*" element={<><LoginPage /><Footer /></>} />
          </Routes>
        ) : boot.user.status !== 'active' ? (
          <Routes>
            <Route path="*" element={<><PendingPage /><Footer /></>} />
          </Routes>
        ) : (
          <Routes>
            <Route element={<Layout />}>
              <Route path="/" element={<TasksPage />} />
              <Route path="/tasks/new" element={<NewTaskPage />} />
              <Route path="/tasks/:id" element={<TaskPage />} />
              <Route path="/requests/:id" element={<RequestPage />} />
              <Route path="/guide" element={<GuidePage />} />
              <Route path="/profile" element={<ProfilePage />} />
              {boot.user.role === 'admin' && <Route path="/admin/*" element={<AdminPage />} />}
              <Route path="/login" element={<Navigate to="/" replace />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Route>
          </Routes>
        )}
      </Router>
    </Session.Provider>
  );
}
