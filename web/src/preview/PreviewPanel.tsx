import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TaskAgent, AgentState } from '../agent/TaskAgent';
import { resolveConfig } from './config';
import { PreviewRunner, type PreviewState } from './runner';
import SlackPreview from './SlackPreview';
import { Alert, Spinner } from '../components/ui';

function depsKey(agent: TaskAgent): string {
  const a = agent.ws.files.get('package.json')?.length ?? 0;
  const b = agent.ws.files.get('package-lock.json')?.length ?? 0;
  return `${a}:${b}:${agent.ws.readText('package.json') ?? ''}`.slice(0, 5000);
}

export default function PreviewPanel({ agent, state, onAskMock }: { agent: TaskAgent; state: AgentState; onAskMock: () => void }) {
  const { t } = useTranslation();
  const [runnerState, setRunnerState] = useState<PreviewState | null>(null);
  const [showLogs, setShowLogs] = useState(false);
  const [showMock, setShowMock] = useState(false);
  const runner = useRef<PreviewRunner | null>(null);
  // eslint-disable-next-line react-hooks/exhaustive-deps
  const { config, error } = useMemo(() => resolveConfig(agent.ws, agent.detail.repository.previewConfig), [agent, state.changesVersion]);
  const canRun = state.sandbox === 'ready' && config.type !== 'mock';

  useEffect(() => {
    if (state.mockPreview) setShowMock(true);
  }, [state.mockPreview]);

  useEffect(() => () => void runner.current?.stop(), []);

  const start = async () => {
    const wc = await agent.getSandbox();
    if (!wc) return;
    runner.current ??= new PreviewRunner(wc, setRunnerState);
    setShowMock(false);
    await runner.current.start(config, depsKey(agent));
  };
  const stop = () => runner.current?.stop();
  const phase = runnerState?.phase ?? 'idle';
  const busy = ['installing', 'seeding', 'building', 'starting'].includes(phase);

  return (
    <div className="flex h-full flex-col">
      <div className="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 text-xs dark:border-slate-800">
        <span className="rounded-sm bg-slate-100 px-2 py-0.5 font-medium dark:bg-slate-800">{t(`preview.type.${config.type}`)}</span>
        <span className="text-slate-500">{t(`preview.source.${config.source}`)}</span>
        {state.mockPreview && (
          <button className={`rounded-sm px-2 py-0.5 ${showMock ? 'bg-amber-100 text-amber-800' : 'text-amber-700 underline'}`} onClick={() => setShowMock(!showMock)}>🖼 {t('preview.type.mock')}</button>
        )}
        <div className="ml-auto flex items-center gap-2">
          {canRun && (phase === 'idle' || phase === 'error' ? (
            <button className="btn-primary py-1 text-xs" onClick={start}>▶ {t('preview.start')}</button>
          ) : (
            <>
              <button className="btn-secondary py-1 text-xs" onClick={start} disabled={busy}>↻ {t('preview.restart')}</button>
              <button className="btn-ghost py-1 text-xs" onClick={stop}>■ {t('preview.stopBtn')}</button>
            </>
          ))}
          {runnerState && <button className="btn-ghost py-1 text-xs" onClick={() => setShowLogs(!showLogs)}>{t('preview.logs')}</button>}
        </div>
      </div>
      {error && <div className="p-2"><Alert kind="warn">{t('preview.configError', { error })}</Alert></div>}
      {state.sandbox === 'booting' && <div className="flex items-center gap-2 p-3 text-xs text-slate-500"><Spinner className="h-3 w-3" /> {t('task.loadingSandbox')}</div>}
      {(state.sandbox === 'unsupported' || state.sandbox === 'failed') && (
        <div className="p-3">
          <Alert kind="warn">
            {state.sandbox === 'failed'
              ? t('task.sandboxFailed', { error: state.sandboxReason ?? '' })
              : state.sandboxReason === 'insecure'
                ? t('task.sandboxInsecure', { url: `https://${location.host}${location.pathname}` })
                : t('task.sandboxUnavailable')}
          </Alert>
        </div>
      )}
      {busy && <div className="flex items-center gap-2 px-3 py-2 text-sm text-slate-600"><Spinner /> {t(`preview.phase.${phase}`)}</div>}
      {phase === 'error' && <div className="p-3"><Alert kind="error">{t('preview.phase.error')}: {runnerState?.error}</Alert></div>}
      {showLogs && runnerState && <pre className="max-h-48 overflow-auto bg-slate-900 p-2 font-mono text-[11px] text-slate-200">{runnerState.log || '…'}</pre>}

      <div className="relative min-h-0 flex-1 p-2">
        {showMock && state.mockPreview ? (
          <div className="flex h-full flex-col">
            <div className="mb-1 rounded-sm bg-amber-100 px-2 py-1 text-xs text-amber-900">⚠ {t('preview.mockBadge')} {state.mockPreview.title && `— ${state.mockPreview.title}`}</div>
            <iframe title="mock" className="w-full flex-1 rounded-sm border border-slate-300 bg-white" sandbox="allow-scripts" srcDoc={state.mockPreview.html} />
          </div>
        ) : phase === 'ready' && runnerState?.mockUrl ? (
          <SlackPreview mockUrl={runnerState.mockUrl} />
        ) : phase === 'ready' && runnerState?.url ? (
          <div className="flex h-full flex-col">
            <div className="mb-1 flex items-center gap-2 text-xs">
              <code className="flex-1 truncate rounded-sm bg-slate-100 px-2 py-0.5 dark:bg-slate-800">{runnerState.url}</code>
              <a className="text-brand-600 underline" href={runnerState.url} target="_blank" rel="noreferrer">{t('preview.openNew')}</a>
            </div>
            <iframe title="preview" className="w-full flex-1 rounded-sm border border-slate-300 bg-white" src={runnerState.url} allow="cross-origin-isolated" />
          </div>
        ) : !canRun && !busy ? (
          <div className="space-y-3 p-4 text-sm">
            {config.type === 'mock' && <p className="text-slate-600 dark:text-slate-300">{t('preview.mockOnly')}</p>}
            <button className="btn-secondary" onClick={onAskMock} disabled={state.busy}>🖼 {t('preview.askMock')}</button>
          </div>
        ) : null}
      </div>
    </div>
  );
}
