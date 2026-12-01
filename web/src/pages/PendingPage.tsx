import { useTranslation } from 'react-i18next';
import { post } from '../lib/api';
import { useSession } from '../lib/session';

export default function PendingPage() {
  const { t } = useTranslation();
  const { reload } = useSession();
  return (
    <div className="flex min-h-screen items-center justify-center px-4">
      <div className="card max-w-md text-center">
        <div className="mb-3 text-4xl">⏳</div>
        <h1 className="mb-2 text-xl font-bold">{t('pending.title')}</h1>
        <p className="mb-6 text-sm text-slate-600 dark:text-slate-300">{t('pending.body')}</p>
        <div className="flex justify-center gap-2">
          <button className="btn-primary" onClick={() => reload()}>{t('pending.reload')}</button>
          <button className="btn-ghost" onClick={async () => { await post('/api/auth/logout'); await reload(); }}>{t('nav.logout')}</button>
        </div>
      </div>
    </div>
  );
}
