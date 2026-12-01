import { useTranslation } from 'react-i18next';
import { useSession } from '../lib/session';

/** Shown on every page. AGPL-3.0 requires offering the source code to users of the service. */
export default function Footer() {
  const { t } = useTranslation();
  const { boot } = useSession();
  return (
    <footer className="border-t border-slate-200 px-4 py-3 text-center text-xs text-slate-500 dark:border-slate-800">
      EasyDev · <a className="underline" href={boot.sourceUrl ?? 'https://github.com/haru-sudo/EasyDev'} target="_blank" rel="noreferrer">{t('footer.source')}</a> · {t('footer.license')}
    </footer>
  );
}
