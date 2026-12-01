import { createTwoFilesPatch } from 'diff';

const enc = new TextEncoder();
const dec = new TextDecoder('utf-8', { fatal: true });

export const IGNORED_DIRS = new Set(['node_modules', '.git', 'dist', 'build', '.next', '.nuxt', '.cache', 'coverage', '.turbo', 'vendor', '__pycache__', '.venv']);

export function isTextLike(data: Uint8Array): boolean {
  const n = Math.min(data.length, 8000);
  for (let i = 0; i < n; i++) if (data[i] === 0) return false;
  try {
    dec.decode(data.subarray(0, Math.min(data.length, 200000)));
    return true;
  } catch {
    return false;
  }
}

export function toBase64(data: Uint8Array): string {
  let s = '';
  const chunk = 0x8000;
  for (let i = 0; i < data.length; i += chunk) s += String.fromCharCode(...data.subarray(i, i + chunk));
  return btoa(s);
}

export function fromBase64(b64: string): Uint8Array {
  const s = atob(b64);
  const out = new Uint8Array(s.length);
  for (let i = 0; i < s.length; i++) out[i] = s.charCodeAt(i);
  return out;
}

function sameBytes(a: Uint8Array | undefined, b: Uint8Array | undefined): boolean {
  if (!a || !b || a.length !== b.length) return false;
  for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) return false;
  return true;
}

export interface FileChange {
  path: string;
  kind: 'added' | 'modified' | 'deleted';
  before: string | null;
  after: string | null;
  binary: boolean;
}

type Listener = () => void;

/**
 * The member's working copy: the repository at the task's base commit plus their edits.
 * "touched" files are sent to the server; a touched file that equals the base again is
 * still sent so that a revert also reaches the branch.
 */
export class Workspace {
  readonly base = new Map<string, Uint8Array>();
  readonly files = new Map<string, Uint8Array>();
  readonly touched = new Set<string>();
  private listeners = new Set<Listener>();
  /** Called after every write so the sandbox can mirror it. */
  onWrite?: (path: string, data: Uint8Array | null) => void | Promise<void>;

  load(entries: { path: string; data: Uint8Array }[]) {
    for (const e of entries) {
      this.base.set(e.path, e.data);
      this.files.set(e.path, e.data);
    }
  }

  /** Re-apply edits saved on the server. */
  applySnapshot(files: { path: string; content: string | null; deleted: boolean }[]) {
    for (const f of files) {
      this.touched.add(f.path);
      if (f.deleted) this.files.delete(f.path);
      else this.files.set(f.path, fromBase64(f.content ?? ''));
    }
  }

  subscribe(fn: Listener): () => void {
    this.listeners.add(fn);
    return () => this.listeners.delete(fn);
  }

  private emit() {
    this.listeners.forEach((l) => l());
  }

  has(path: string) {
    return this.files.has(path);
  }

  readText(path: string): string | null {
    const d = this.files.get(path);
    if (!d) return null;
    if (!isTextLike(d)) throw new Error('This is a binary file and cannot be shown as text.');
    return new TextDecoder().decode(d);
  }

  async write(path: string, content: string | Uint8Array) {
    const data = typeof content === 'string' ? enc.encode(content) : content;
    this.files.set(path, data);
    this.touched.add(path);
    await this.onWrite?.(path, data);
    this.emit();
  }

  async remove(path: string) {
    this.files.delete(path);
    this.touched.add(path);
    await this.onWrite?.(path, null);
    this.emit();
  }

  /** Paths of every file under a directory (ignoring build/dependency folders). */
  list(dir = ''): string[] {
    const prefix = dir === '' || dir === '.' ? '' : dir.replace(/\/$/, '') + '/';
    const out: string[] = [];
    for (const p of this.files.keys()) {
      if (prefix && !p.startsWith(prefix)) continue;
      if (p.split('/').some((seg) => IGNORED_DIRS.has(seg))) continue;
      out.push(p);
    }
    return out.sort();
  }

  /** Snapshot of the editable state, used for undo checkpoints. */
  checkpoint(): Map<string, Uint8Array | null> {
    const snap = new Map<string, Uint8Array | null>();
    for (const p of this.touched) snap.set(p, this.files.get(p) ?? null);
    return snap;
  }

  async restore(snap: Map<string, Uint8Array | null>) {
    const all = new Set([...this.touched, ...snap.keys()]);
    for (const p of all) {
      const target = snap.has(p) ? snap.get(p)! : this.base.get(p) ?? null;
      const current = this.files.get(p) ?? null;
      if (target === current) continue;
      if (target === null) {
        this.files.delete(p);
        await this.onWrite?.(p, null);
      } else {
        this.files.set(p, target);
        await this.onWrite?.(p, target);
      }
    }
    // Keep every path touched: a file reverted to its original must still reach the branch.
    all.forEach((p) => this.touched.add(p));
    this.emit();
  }

  changes(): FileChange[] {
    const out: FileChange[] = [];
    for (const path of [...this.touched].sort()) {
      const before = this.base.get(path);
      const after = this.files.get(path);
      if (sameBytes(before, after) || (!before && !after)) continue;
      const binary = (before && !isTextLike(before)) || (after && !isTextLike(after)) || false;
      out.push({
        path,
        kind: !before ? 'added' : !after ? 'deleted' : 'modified',
        before: before && !binary ? new TextDecoder().decode(before) : null,
        after: after && !binary ? new TextDecoder().decode(after) : null,
        binary,
      });
    }
    return out;
  }

  unifiedDiff(): string {
    return this.changes()
      .map((c) => (c.binary ? `Binary file ${c.path} (${c.kind})\n` : createTwoFilesPatch(c.kind === 'added' ? '/dev/null' : 'a/' + c.path, c.kind === 'deleted' ? '/dev/null' : 'b/' + c.path, c.before ?? '', c.after ?? '', '', '', { context: 3 })))
      .join('\n');
  }

  /** Payload for PUT /api/tasks/{id}/files */
  snapshotPayload() {
    return [...this.touched].map((path) => {
      const d = this.files.get(path);
      return d ? { path, content: toBase64(d), deleted: false } : { path, content: null, deleted: true };
    });
  }
}
