import type { WebContainer } from '@webcontainer/api';
import { ApiError, get, postSse, put, url } from '../lib/api';
import type { ChatMessage, ContentBlock, TaskDetail } from '../lib/types';
import { gunzip, parseTar } from '../sandbox/tar';
import { bootSandbox, sandboxSupported, sandboxUnsupportedReason, toTree, writeSandboxFile } from '../sandbox/webcontainer';
import { fromBase64, toBase64, Workspace } from '../sandbox/workspace';
import { executeTool, WRITE_TOOLS, type ToolCall, type ToolOutcome } from './tools';

export type Phase = 'loading' | 'ready' | 'error';

export interface StreamingState {
  blocks: { kind: 'text' | 'tool' | 'thinking'; text: string; name?: string; id?: string; inputChars?: number }[];
}

export interface AgentState {
  phase: Phase;
  loadError: string | null;
  sandbox: 'unsupported' | 'booting' | 'ready' | 'failed';
  /** Why commands/live previews are unavailable: the page is not on https, the browser lacks support, or the start-up error. */
  sandboxReason: 'insecure' | 'browser' | string | null;
  messages: ChatMessage[];
  busy: boolean;
  streaming: StreamingState | null;
  runningTools: string[];
  error: { code: string; retry: boolean } | null;
  pendingToolUseIds: string[];
  canUndo: boolean;
  commandOutput: Record<string, string>;
  mockPreview: { html: string; title: string } | null;
  usage: { usedToday: number; limit: number };
  changesVersion: number;
}

const MAX_ROUNDS = 60;

function withTimeout<T>(p: Promise<T>, ms: number): Promise<T> {
  return Promise.race([p, new Promise<T>((_, reject) => setTimeout(() => reject(new Error('Sandbox start timed out')), ms))]);
}

/** Drives the browser side of a task: workspace, sandbox, and the tool-use loop. */
export class TaskAgent {
  readonly ws = new Workspace();
  private wc: Promise<WebContainer | null> | null = null;
  private listeners = new Set<() => void>();
  private abort: AbortController | null = null;
  private stopRequested = false;
  private checkpoints: Map<string, Uint8Array | null>[] = [];
  private pendingNote = '';
  state: AgentState;

  constructor(public detail: TaskDetail, private texts: { undoNote: string }) {
    this.state = {
      phase: 'loading',
      loadError: null,
      sandbox: sandboxSupported() ? 'booting' : 'unsupported',
      sandboxReason: sandboxSupported() ? null : sandboxUnsupportedReason(),
      messages: detail.messages,
      busy: false,
      streaming: null,
      runningTools: [],
      error: null,
      pendingToolUseIds: detail.pendingToolUseIds,
      canUndo: false,
      commandOutput: {},
      mockPreview: null,
      usage: detail.usage,
      changesVersion: 0,
    };
    this.ws.subscribe(() => this.set({ changesVersion: this.state.changesVersion + 1 }));
  }

  subscribe(fn: () => void) {
    this.listeners.add(fn);
    return () => this.listeners.delete(fn);
  }

  private set(patch: Partial<AgentState>) {
    this.state = { ...this.state, ...patch };
    this.listeners.forEach((l) => l());
  }

  get taskId() {
    return this.detail.task.id;
  }

  async init() {
    try {
      const res = await fetch(url(`/api/tasks/${this.taskId}/archive`), { credentials: 'same-origin' });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const tar = await gunzip(await res.arrayBuffer());
      this.ws.load(parseTar(tar));
      this.ws.applySnapshot(this.detail.files);
      this.set({ phase: 'ready' });
    } catch (e) {
      this.set({ phase: 'error', loadError: (e as Error).message });
      return;
    }
    if (sandboxSupported()) {
      this.wc = (async () => {
        try {
          const wc = await withTimeout(bootSandbox(), 90000);
          await wc.mount(toTree(this.ws.files));
          this.ws.onWrite = (p, d) => writeSandboxFile(wc, p, d);
          this.set({ sandbox: 'ready' });
          return wc;
        } catch (e) {
          console.error(e);
          this.set({ sandbox: 'failed', sandboxReason: (e as Error)?.message || String(e) });
          return null;
        }
      })();
    } else {
      this.wc = Promise.resolve(null);
    }
  }

  getSandbox = (): Promise<WebContainer | null> => this.wc ?? Promise.resolve(null);

  // ---- conversation -------------------------------------------------------

  async sendUser(text: string) {
    if (this.state.busy) return;
    this.checkpoints.push(this.ws.checkpoint());
    const full = this.pendingNote ? `${this.pendingNote}\n\n${text}` : text;
    this.pendingNote = '';
    this.addLocal('user', [{ type: 'text', text: full }]);
    await this.loop({ kind: 'user', text: full });
  }

  async retry() {
    await this.loop({ kind: 'retry' });
  }

  async resume() {
    const last = this.state.messages[this.state.messages.length - 1];
    if (!last || last.role !== 'assistant') return;
    const results = await this.runTools(last.content);
    if (results) await this.loop({ kind: 'tool_results', results });
  }

  stop() {
    this.stopRequested = true;
    this.abort?.abort();
  }

  async undo() {
    const snap = this.checkpoints.pop();
    if (!snap) return;
    await this.ws.restore(snap);
    await this.saveFiles();
    this.pendingNote = this.texts.undoNote;
    this.set({ canUndo: this.checkpoints.length > 0 });
  }

  private addLocal(role: 'user' | 'assistant', content: ContentBlock[]) {
    const viewer = this.detail?.viewer;
    const author = role === 'user' && this.detail && !this.detail.task.isOwner && viewer ? viewer : null;
    const msg: ChatMessage = { id: -Date.now(), role, content, createdAt: Math.floor(Date.now() / 1000), author };
    this.set({ messages: [...this.state.messages, msg] });
  }

  private async loop(first: Record<string, unknown>) {
    this.stopRequested = false;
    this.set({ busy: true, error: null, pendingToolUseIds: [] });
    let body: Record<string, unknown> | null = first;
    let rounds = 0;
    try {
      while (body && !this.stopRequested) {
        if (body.kind === 'tool_results') {
          this.addLocal('user', (body.results as ToolOutcome[]).map((r) => ({ type: 'tool_result', ...r })));
        }
        const done = await this.callModel(body);
        body = null;
        if (!done) break;
        const content = done.content as ContentBlock[];
        if (content.length) this.addLocal('assistant', content);
        this.set({ usage: done.usage });
        const stop = done.stopReason as string | null;
        if (stop === 'refusal') {
          this.set({ error: { code: 'refusal', retry: false } });
          break;
        }
        const hasTools = content.some((b) => b.type === 'tool_use');
        if (hasTools && (stop === 'tool_use' || stop === 'max_tokens')) {
          if (++rounds > MAX_ROUNDS) {
            this.set({ pendingToolUseIds: content.filter((b) => b.type === 'tool_use').map((b) => (b as { id: string }).id) });
            break;
          }
          const results = await this.runTools(content);
          if (!results || this.stopRequested) {
            this.set({ pendingToolUseIds: content.filter((b) => b.type === 'tool_use').map((b) => (b as { id: string }).id) });
            break;
          }
          body = { kind: 'tool_results', results };
        } else if (stop === 'max_tokens') {
          this.set({ error: { code: 'max_tokens', retry: false } });
        }
      }
    } finally {
      this.set({ busy: false, streaming: null, runningTools: [], canUndo: this.checkpoints.length > 0 });
      if (this.stopRequested) await this.refresh();
    }
  }

  /** One SSE call. Returns the "done" payload or null on error. */
  private async callModel(body: Record<string, unknown>): Promise<{ content: ContentBlock[]; stopReason: string | null; usage: AgentState['usage'] } | null> {
    this.abort = new AbortController();
    const streaming: StreamingState = { blocks: [] };
    this.set({ streaming: { blocks: [] } });
    let result: { content: ContentBlock[]; stopReason: string | null; usage: AgentState['usage'] } | null = null;
    try {
      // Do not wait for the sandbox here: it may still be booting (or never boot offline).
      const canRunCommands = this.state.sandbox === 'ready' || this.state.sandbox === 'booting';
      await postSse(
        `/api/tasks/${this.taskId}/turn`,
        { ...body, canRunCommands },
        (event, data) => {
          if (event === 'delta') {
            const i = data.i as number;
            if (data.t === 'text_start') streaming.blocks[i] = { kind: 'text', text: '' };
            else if (data.t === 'text') {
              streaming.blocks[i] ??= { kind: 'text', text: '' };
              streaming.blocks[i].text += data.d;
            } else if (data.t === 'tool_start') streaming.blocks[i] = { kind: 'tool', text: '', name: data.name, id: data.id, inputChars: 0 };
            else if (data.t === 'tool_input' && streaming.blocks[i]) streaming.blocks[i].inputChars = (streaming.blocks[i].inputChars ?? 0) + (data.n as number);
            else if (data.t === 'thinking') streaming.blocks[i] = { kind: 'thinking', text: '' };
            this.set({ streaming: { blocks: [...streaming.blocks] } });
          } else if (event === 'done') {
            result = { content: data.content, stopReason: data.stopReason, usage: data.usage };
          } else if (event === 'error') {
            this.set({ error: { code: data.message ?? 'failed', retry: !!data.retry } });
          }
        },
        this.abort.signal,
      );
    } catch (e) {
      if ((e as Error).name === 'AbortError') return null;
      const code = e instanceof ApiError ? e.code : 'connection';
      const retry = code === 'connection' || code === 'retry_needed';
      this.set({ error: { code: code === 'retry_needed' ? 'connection' : code, retry } });
      return null;
    } finally {
      this.abort = null;
    }
    return result;
  }

  private async runTools(content: ContentBlock[]): Promise<ToolOutcome[] | null> {
    const calls = content.filter((b): b is ContentBlock & ToolCall => b.type === 'tool_use') as ToolCall[];
    const results: ToolOutcome[] = [];
    let wrote = false;
    for (const call of calls) {
      if (this.stopRequested) return null;
      this.set({ runningTools: [call.id] });
      const r = await executeTool(call, {
        ws: this.ws,
        protectedPatterns: this.detail.repository.protectedPaths,
        getSandbox: this.getSandbox,
        onCommandOutput: (id, chunk) => this.set({ commandOutput: { ...this.state.commandOutput, [id]: ((this.state.commandOutput[id] ?? '') + chunk).slice(-20000) } }),
        onMockPreview: (html, title) => this.set({ mockPreview: { html, title } }),
      });
      if (WRITE_TOOLS.has(call.name) && !r.is_error) wrote = true;
      results.push(r);
    }
    this.set({ runningTools: [] });
    if (wrote) await this.saveFiles();
    return results;
  }

  // ---- persistence ----------------------------------------------------------

  async saveFiles() {
    await put(`/api/tasks/${this.taskId}/files`, { files: this.ws.snapshotPayload() });
  }

  /** Reload conversation (and, for server-side runs, the saved working copy). */
  async refresh(withFiles = false) {
    const d = await get<TaskDetail>(`/api/tasks/${this.taskId}`);
    this.detail = d;
    if (withFiles && this.state.phase === 'ready') {
      for (const f of d.files) {
        const cur = this.ws.files.get(f.path);
        const next = f.deleted ? null : fromBase64(f.content ?? '');
        if (next === null ? cur !== undefined : !cur || toBase64(cur) !== f.content) {
          if (next === null) await this.ws.remove(f.path);
          else await this.ws.write(f.path, next);
        }
      }
    }
    this.set({ messages: d.messages, pendingToolUseIds: d.pendingToolUseIds, usage: d.usage });
    return d;
  }
}
