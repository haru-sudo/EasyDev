import { useTranslation } from 'react-i18next';
import { resetDemo } from './demo';

/** Shown only in the GitHub Pages demo. */
export default function DemoBanner() {
  const { t } = useTranslation();
  return (
    <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-amber-100 px-4 py-1.5 text-center text-xs text-amber-900 dark:bg-amber-900 dark:text-amber-100">
      <span>{t('demo.banner')}</span>
      <button className="underline" onClick={() => { resetDemo(); location.hash = '#/'; location.reload(); }}>{t('demo.reset')}</button>
      <a className="underline" href="https://github.com/haru-sudo/EasyDev">GitHub</a>
    </div>
  );
}
