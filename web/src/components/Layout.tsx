import { NavLink, Outlet } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { patch, post } from '../lib/api';
import { useSession } from '../lib/session';
import { setLocale } from '../i18n';
import Footer from './Footer';

export function LocaleSwitch({ persist = false }: { persist?: boolean }) {
  const { i18n } = useTranslation();
  const change = async (l: 'ja' | 'en') => {
    setLocale(l);
    if (persist) await patch('/api/me', { locale: l }).catch(() => undefined);
  };
  return (
    <select className="rounded-md border border-slate-300 bg-transparent px-1.5 py-1 text-xs dark:border-slate-600" value={i18n.language} onChange={(e) => change(e.target.value as 'ja' | 'en')} aria-label="language">
      <option value="ja">日本語</option>
      <option value="en">English</option>
    </select>
  );
}

export default function Layout() {
  const { t } = useTranslation();
  const { boot, reload } = useSession();
  const user = boot.user!;
  const link = ({ isActive }: { isActive: boolean }) =>
    `rounded-md px-3 py-1.5 text-sm font-medium ${isActive ? 'bg-brand-50 text-brand-700 dark:bg-slate-800 dark:text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'}`;
  const logout = async () => {
    await post('/api/auth/logout');
    await reload();
  };
  return (
    <div className="flex min-h-screen flex-col">
      <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur-sm dark:border-slate-800 dark:bg-slate-950/90">
        <div className="mx-auto flex h-14 max-w-7xl items-center gap-2 px-4">
          <NavLink to="/" className="mr-3 text-base font-bold text-brand-600">{boot.siteName}</NavLink>
          <nav className="flex flex-1 items-center gap-1 overflow-x-auto">
            <NavLink to="/" end className={link}>{t('nav.tasks')}</NavLink>
            <NavLink to="/tasks/new" className={link}>{t('nav.newTask')}</NavLink>
            <NavLink to="/guide" className={link}>{t('nav.guide')}</NavLink>
            {user.role === 'admin' && <NavLink to="/admin" className={link}>{t('nav.admin')}</NavLink>}
          </nav>
          <LocaleSwitch persist />
          <NavLink to="/profile" className="flex items-center gap-2 rounded-md px-2 py-1 text-sm hover:bg-slate-100 dark:hover:bg-slate-800" title={t('nav.profile')}>
            {user.avatarUrl ? <img src={user.avatarUrl} alt="" className="h-7 w-7 rounded-full" /> : <span className="flex h-7 w-7 items-center justify-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">{user.name.slice(0, 1)}</span>}
            <span className="hidden sm:inline">{user.name}</span>
          </NavLink>
          <button className="btn-ghost text-xs" onClick={logout}>{t('nav.logout')}</button>
        </div>
      </header>
      <main className="flex-1">
        <Outlet />
      </main>
      <Footer />
    </div>
  );
}
