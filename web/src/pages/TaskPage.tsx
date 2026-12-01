import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { get, post } from '../lib/api';
import type { TaskDetail, TaskSummary } from '../lib/types';
import { TaskAgent } from '../agent/TaskAgent';
import ChatView from '../components/ChatView';
import ChangesView from '../components/ChangesView';
import ReviewPanel from '../components/ReviewPanel';
import SubmitModal from '../components/SubmitModal';
import PreviewPanel from '../preview/PreviewPanel';
import { Alert, Spinner, StatusBadge } from '../components/ui';
import { useSession } from '../lib/session';

type Tab = 'changes' | 'preview' | 'review';

function useAgent(agent: TaskAgent | null) {
  const subscribe = useCallback((cb: () => void) => (agent ? agent.subscribe(cb) : () => undefined), [agent]);
  return useSyncExternalStore(subscribe, () => agent?.state ?? null);
}

export default function TaskPage() {
  const { id } = useParams();
  const { t } = useTranslation();
  const location = useLocation();
  const nav = useNavigate();
  const [agent, setAgent] = useState<TaskAgent | null>(null);
  const [detail, setDetail] = useState<TaskDetail | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab>('changes');
  const [submitOpen, setSubmitOpen] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const autostarted = useRef(false);
  const state = useAgent(agent);
  const { boot } = useSession();
  const isAdmin = boot.user?.role === 'admin';
  const autoActive = !!detail && detail.task.mode === 'auto' && (detail.task.autoState === 'queued' || detail.task.autoState === 'running');

  // "Just request it" tasks: keep nudging the server while the AI works, and show its progress.
  useEffect(() => {
    if (!autoActive || !agent) return;
    let alive = true;
    (async () => {
      while (alive) {
        try {
          const r = await post<{ task: TaskSummary }>(`/api/tasks/${id}/advance`);
          if (!alive) break;
          const d = await agent.refresh(true);
          setDetail({ ...d, task: { ...d.task, ...r.task } });
          if (r.task.autoState !== 'queued' && r.task.autoState !== 'running') break;
        } catch {
          await new Promise((res) => setTimeout(res, 5000));
        }
        await new Promise((res) => setTimeout(res, 1000));
      }
    })();
    return () => {
      alive = false;
    };
  }, [autoActive, agent, id]);

  useEffect(() => {
    let cancelled = false;
    get<TaskDetail>(`/api/tasks/${id}`)
      .then((d) => {
        if (cancelled) return;
        setDetail(d);
        const a = new TaskAgent(d, { undoNote: t('task.undoNote') });
        setAgent(a);
        a.init();
        if (d.task.status !== 'drafting') setTab('review');
      })
      .catch((e) => setLoadError((e as Error).message));
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id]);

  // First turn: send the original request right after creating the task.
  useEffect(() => {
    if (!agent || !state || state.phase !== 'ready' || autostarted.current) return;
    if ((location.state as { autostart?: boolean } | null)?.autostart && state.messages.length === 0) {
      autostarted.current = true;
      nav('.', { replace: true, state: null });
      agent.sendUser(agent.detail.task.request);
    }
  }, [agent, state, location.state, nav]);

  // Show the AI's mock-up as soon as it arrives.
  useEffect(() => {
    if (state?.mockPreview) setTab('preview');
  }, [state?.mockPreview]);

  // Poll review status while the PR is open.
  useEffect(() => {
    if (!detail?.task.prNumber || ['merged', 'closed'].includes(detail.task.status)) return;
    const timer = setInterval(async () => {
      const d = await get<TaskDetail>(`/api/tasks/${id}`).catch(() => null);
      if (d) setDetail((prev) => (prev ? { ...prev, task: d.task, events: d.events } : d));
    }, 30000);
    return () => clearInterval(timer);
  }, [detail?.task.prNumber, detail?.task.status, id]);

  if (loadError) return <div className="p-8"><Alert kind="error">{loadError}</Alert></div>;
  if (!detail || !agent || !state) return <div className="p-8"><Spinner /></div>;

  const task = detail.task;
  const closed = task.state === 'closed';
  const readOnly = closed || !task.canEdit || autoActive;
  const autoBanner = task.mode === 'auto' || task.autoState ? (
    autoActive ? (
      <Alert>
        <div className="flex items-center gap-2 font-medium"><Spinner /> {task.autoState === 'queued' ? t('task.autoQueued') : t('task.autoRunning', { steps: task.autoSteps + 1 })}</div>
        <div className="mt-1 text-xs">{t('task.autoRunningHelp')}</div>
      </Alert>
    ) : task.autoState === 'failed' ? (
      <Alert kind="error">
        {t('task.autoFailed', { error: task.autoError ?? '' })}
        {boot.user?.role === 'admin' && <button className="btn-secondary ml-3 py-0.5 text-xs" onClick={async () => { await post(`/api/tasks/${id}/auto-retry`); setDetail({ ...detail, task: { ...task, autoState: 'queued', autoError: null, autoSteps: 0 } }); }}>↻ {t('task.autoRetry')}</button>}
      </Alert>
    ) : task.autoState === 'done' && !task.prNumber ? (
      <Alert kind="warn">{t('task.autoNoChange')}</Alert>
    ) : task.autoState === 'done' && task.status !== 'merged' && task.status !== 'closed' ? (
      <Alert kind="success">{t('task.autoDone')} {task.canEdit && <span className="text-xs">{t('task.autoContinue')}</span>}</Alert>
    ) : null
  ) : null;
  const changes = state.phase === 'ready' ? agent.ws.changes() : [];
  const errorText = state.error ? t(`task.errors.${state.error.code}`, { defaultValue: t('task.errors.failed') }) : null;

  const sync = async () => {
    const r = await post<{ task: TaskSummary }>(`/api/tasks/${id}/sync`);
    const d = await get<TaskDetail>(`/api/tasks/${id}`);
    setDetail({ ...d, task: { ...d.task, ...r.task } });
  };

  const onSubmitted = async (summary: TaskSummary) => {
    setSubmitOpen(false);
    setNotice(t('submit.done'));
    const d = await get<TaskDetail>(`/api/tasks/${id}`);
    agent.detail = d;
    setDetail({ ...d, task: { ...d.task, ...summary } });
    setTab('review');
  };

  const closeTask = async () => {
    if (!confirm(t('task.closeConfirm'))) return;
    await post(`/api/tasks/${id}/close`);
    nav('/');
  };

  const usageText = state.usage.limit > 0 ? t('task.usage', { used: state.usage.usedToday.toLocaleString(), limit: state.usage.limit.toLocaleString() }) : t('task.usage', { used: state.usage.usedToday.toLocaleString(), limit: t('task.unlimited') });

  return (
    <div className="flex h-[calc(100vh-3.5rem)] flex-col">
 {!task.isOwner && task.canEdit && !closed && <div className="border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{t('task.adminTakeover', { name: task.userName })}</div>}
      <div className="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-white px-4 py-2.5 dark:border-slate-800 dark:bg-slate-900">
        <Link to="/" className="text-slate-400 hover:text-slate-700">←</Link>
        <div className="min-w-0 flex-1">
          <div className="truncate font-semibold">{task.title}</div>
          <div className="text-xs text-slate-500">
            {isAdmin ? `${task.repository} · ${task.branch}` : (task.repository ?? '').split('/').pop()}
            {!task.isOwner && ` · ${task.userName}`}
          </div>
        </div>
        <StatusBadge status={task.status} />
        {!closed && (
          <>
            <button className="btn-secondary" onClick={() => setTab('preview')}>▶ {t('task.preview')}</button>
            <button className="btn-primary" disabled={readOnly || state.busy || changes.length === 0} onClick={() => setSubmitOpen(true)}>
              {task.prNumber ? t('task.resubmit') : t('task.submit')}
            </button>
          </>
        )}
      </div>
      {notice && <div className="px-4 pt-2"><Alert kind="success">{notice}</Alert></div>}
      {autoBanner && <div className="px-4 pt-2">{autoBanner}</div>}
      {closed && <div className="px-4 pt-2"><Alert>{t('task.closed')}</Alert></div>}

      <div className="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <section className="flex min-h-0 flex-col border-r border-slate-200 dark:border-slate-800">
          {state.phase === 'loading' && <div className="flex items-center gap-2 p-3 text-sm text-slate-500"><Spinner /> {t('task.loadingRepo')}</div>}
          {state.phase === 'error' && <div className="p-3"><Alert kind="error">{state.loadError}</Alert></div>}
          <div className="min-h-0 flex-1">
            <ChatView state={state} disabled={readOnly || state.busy || state.phase !== 'ready' || state.pendingToolUseIds.length > 0} onSend={(text) => agent.sendUser(text)} />
          </div>
          <div className="flex flex-wrap items-center gap-2 border-t border-slate-200 px-3 py-1.5 text-xs dark:border-slate-800">
            {errorText && <span className="text-red-600">{errorText}</span>}
            {state.error?.retry && <button className="btn-secondary py-0.5 text-xs" onClick={() => agent.retry()}>↻ {t('task.retry')}</button>}
            {!state.busy && state.pendingToolUseIds.length > 0 && !readOnly && <button className="btn-secondary py-0.5 text-xs" onClick={() => agent.resume()}>▶ {t('task.resume')}</button>}
            {state.busy && <button className="btn-ghost py-0.5 text-xs" onClick={() => agent.stop()}>■ {t('task.stop')}</button>}
            {state.canUndo && !state.busy && !readOnly && <button className="btn-ghost py-0.5 text-xs" onClick={() => agent.undo()}>↶ {t('task.undo')}</button>}
            <span className="ml-auto text-slate-400">{usageText}</span>
          </div>
        </section>
        <section className="flex min-h-0 flex-col">
          <div className="flex border-b border-slate-200 text-sm dark:border-slate-800">
            {(['changes', 'preview', 'review'] as Tab[]).map((k) => (
              <button key={k} onClick={() => setTab(k)} className={`px-4 py-2 font-medium ${tab === k ? 'border-b-2 border-brand-500 text-brand-600' : 'text-slate-500 hover:text-slate-800'}`}>
                {t(`task.${k}`)}{k === 'changes' && changes.length > 0 && <span className="ml-1 rounded-full bg-brand-100 px-1.5 text-xs text-brand-700">{changes.length}</span>}
              </button>
            ))}
            {!readOnly && !task.prNumber && <button className="ml-auto px-3 text-xs text-slate-400 hover:text-red-600" onClick={closeTask}>{t('task.closeTask')}</button>}
          </div>
          <div className="min-h-0 flex-1">
            {/* Panels stay mounted so a running preview survives tab switches. */}
            <div className={tab === 'changes' ? 'h-full' : 'hidden'}>{state.phase === 'ready' && <ChangesView ws={agent.ws} version={state.changesVersion} />}</div>
            <div className={tab === 'preview' ? 'h-full' : 'hidden'}>{state.phase === 'ready' && <PreviewPanel agent={agent} state={state} onAskMock={() => { setTab('preview'); agent.sendUser(t('preview.mockPrompt')); }} />}</div>
            <div className={tab === 'review' ? 'h-full' : 'hidden'}><ReviewPanel detail={detail} technical={isAdmin} onSync={sync} onAskFix={(body) => agent.sendUser(t('task.fixPrompt', { body }))} /></div>
          </div>
        </section>
      </div>
      {submitOpen && <SubmitModal agent={agent} onClose={() => setSubmitOpen(false)} onDone={onSubmitted} />}
    </div>
  );
}
