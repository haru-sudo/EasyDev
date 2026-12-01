import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { StatusBadge } from '../components/ui';
import type { DisplayStatus } from '../lib/types';

const STATUSES: DisplayStatus[] = ['drafting', 'waiting_review', 'in_review', 'changes_requested', 'approved', 'merged', 'closed'];

/** Plain-language guide for people who are new to software development. */
export default function GuidePage() {
  const { t } = useTranslation();
  const list = <T,>(key: string) => t(key, { returnObjects: true }) as unknown as T[];
  const flow = list<{ title: string; body: string }>('guide.flow');
  const ways = list<{ title: string; body: string }>('guide.ways');
  const words = list<{ term: string; body: string }>('guide.words');
  const faq = list<{ q: string; a: string }>('guide.faq');
  return (
    <div className="mx-auto max-w-3xl space-y-8 px-4 py-8">
      <div>
        <h1 className="text-2xl font-bold">{t('guide.title')}</h1>
        <p className="mt-2 text-slate-600 dark:text-slate-300">{t('guide.intro')}</p>
      </div>

      <section>
        <h2 className="mb-3 text-lg font-semibold">{t('guide.flowTitle')}</h2>
        <ol className="grid gap-2 sm:grid-cols-5">
          {flow.map((s, i) => (
            <li key={i} className="card p-3">
              <div className="mb-1 flex h-7 w-7 items-center justify-center rounded-full bg-brand-500 text-sm font-bold text-white">{i + 1}</div>
              <div className="font-semibold">{s.title}</div>
              <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">{s.body}</p>
            </li>
          ))}
        </ol>
      </section>

      <section>
        <h2 className="mb-3 text-lg font-semibold">{t('guide.waysTitle')}</h2>
        <div className="grid gap-2 sm:grid-cols-3">
          {ways.map((w, i) => (
            <div key={i} className="card p-4">
              <div className="font-semibold">{w.title}</div>
              <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">{w.body}</p>
            </div>
          ))}
        </div>
      </section>

      <section id="status">
        <h2 className="mb-3 text-lg font-semibold">{t('guide.statusTitle')}</h2>
        <div className="card divide-y divide-slate-100 p-0 dark:divide-slate-800">
          {STATUSES.map((s) => (
            <div key={s} className="flex items-center gap-3 px-4 py-2.5">
              <span className="w-36 shrink-0"><StatusBadge status={s} /></span>
              <span className="text-sm">{t(`status.help.${s}`)}</span>
            </div>
          ))}
        </div>
      </section>

      <section>
        <h2 className="mb-3 text-lg font-semibold">{t('guide.wordsTitle')}</h2>
        <dl className="card space-y-3">
          {words.map((w, i) => (
            <div key={i}>
              <dt className="font-semibold">{w.term}</dt>
              <dd className="text-sm text-slate-600 dark:text-slate-300">{w.body}</dd>
            </div>
          ))}
        </dl>
      </section>

      <section>
        <h2 className="mb-3 text-lg font-semibold">{t('guide.faqTitle')}</h2>
        <div className="space-y-2">
          {faq.map((f, i) => (
            <details key={i} className="card p-4">
              <summary className="cursor-pointer font-medium">{f.q}</summary>
              <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">{f.a}</p>
            </details>
          ))}
        </div>
      </section>

      <p className="text-xs text-slate-500">{t('guide.adminNote')}</p>
      <Link to="/tasks/new" className="btn-primary">{t('guide.start')} →</Link>
    </div>
  );
}
