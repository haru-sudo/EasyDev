import { configureAPIKey, WebContainer, type FileSystemTree, type WebContainerProcess } from '@webcontainer/api';

let instance: Promise<WebContainer> | null = null;

/** WebContainers need cross-origin isolation and a Chromium-class browser. */
export function sandboxSupported(): boolean {
  return typeof window !== 'undefined' && window.crossOriginIsolated === true && typeof SharedArrayBuffer !== 'undefined';
}

/** Why sandboxSupported() is false: cross-origin isolation only works on https (or localhost). */
export function sandboxUnsupportedReason(): 'insecure' | 'browser' {
  return typeof window !== 'undefined' && window.isSecureContext === false ? 'insecure' : 'browser';
}

/** Optional StackBlitz WebContainer API key (required by StackBlitz for some commercial deployments). */
export function setSandboxApiKey(key: string | null | undefined) {
  if (key) configureAPIKey(key);
}

export function bootSandbox(): Promise<WebContainer> {
  if (!instance) {
    instance = WebContainer.boot({ coep: 'credentialless', workdirName: 'project' });
  }
  return instance;
}

export function toTree(files: Map<string, Uint8Array>): FileSystemTree {
  const root: FileSystemTree = {};
  for (const [path, data] of files) {
    const parts = path.split('/');
    let dir = root;
    for (let i = 0; i < parts.length - 1; i++) {
      const seg = parts[i];
      const node = dir[seg];
      if (!node || !('directory' in node)) dir[seg] = { directory: {} };
      dir = (dir[seg] as { directory: FileSystemTree }).directory;
    }
    dir[parts[parts.length - 1]] = { file: { contents: data } };
  }
  return root;
}

export async function writeSandboxFile(wc: WebContainer, path: string, data: Uint8Array | null) {
  if (data === null) {
    await wc.fs.rm(path, { force: true });
    return;
  }
  const dir = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
  if (dir) await wc.fs.mkdir(dir, { recursive: true });
  await wc.fs.writeFile(path, data);
}

const ANSI = /\x1b\[[0-9;?]*[A-Za-z]|\x1b\][^\x07]*\x07/g;
export const stripAnsi = (s: string) => s.replace(ANSI, '').replace(/\r(?!\n)/g, '\n');

export interface CommandResult {
  exitCode: number | null;
  output: string;
  timedOut: boolean;
}

/** Runs a shell command, collecting (truncated) output. */
export async function runCommand(
  wc: WebContainer,
  command: string,
  opts: { timeoutMs?: number; env?: Record<string, string>; onOutput?: (chunk: string) => void } = {},
): Promise<CommandResult> {
  const proc = await wc.spawn('jsh', ['-c', command], { env: opts.env, output: true });
  let output = '';
  const max = 60000;
  proc.output.pipeTo(
    new WritableStream({
      write(chunk) {
        const clean = stripAnsi(chunk);
        opts.onOutput?.(clean);
        if (output.length < max * 2) output += clean;
      },
    }),
  ).catch(() => undefined);
  let timedOut = false;
  const timer = setTimeout(() => {
    timedOut = true;
    proc.kill();
  }, opts.timeoutMs ?? 120000);
  const exitCode = await proc.exit.catch(() => null);
  clearTimeout(timer);
  if (output.length > max) output = output.slice(0, max / 3) + '\n...[output truncated]...\n' + output.slice(-max / 2);
  return { exitCode: timedOut ? null : exitCode, output, timedOut };
}

export async function spawnLongRunning(wc: WebContainer, command: string, env: Record<string, string>, onOutput: (s: string) => void): Promise<WebContainerProcess> {
  const proc = await wc.spawn('jsh', ['-c', command], { env, output: true });
  proc.output.pipeTo(new WritableStream({ write: (c) => onOutput(stripAnsi(c)) })).catch(() => undefined);
  return proc;
}
