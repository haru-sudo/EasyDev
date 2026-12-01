import type { WebContainer } from '@webcontainer/api';
import type { Workspace } from '../sandbox/workspace';
import { IGNORED_DIRS } from '../sandbox/workspace';
import { runCommand } from '../sandbox/webcontainer';

export interface ToolCall {
  id: string;
  name: string;
  input: Record<string, unknown>;
}

export interface ToolOutcome {
  tool_use_id: string;
  content: string;
  is_error?: boolean;
}

export interface ToolContext {
  ws: Workspace;
  protectedPatterns: string[];
  getSandbox: () => Promise<WebContainer | null>;
  onCommandOutput?: (callId: string, chunk: string) => void;
  onMockPreview?: (html: string, title: string) => void;
}

/** Same glob rules as the server's PathPolicy. */
export function globToRegExp(glob: string): RegExp {
  let re = '';
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i];
    if (c === '*') {
      if (glob[i + 1] === '*') {
        i++;
        if (glob[i + 1] === '/') {
          i++;
          re += '(?:.*/)?';
        } else re += '.*';
      } else re += '[^/]*';
    } else if (c === '?') re += '[^/]';
    else re += c.replace(/[.+^${}()|[\]\\]/g, '\\$&');
  }
  return new RegExp('^' + re + '$');
}

export function normalizePath(path: unknown): string {
  if (typeof path !== 'string' || path.trim() === '') throw new Error('path is required');
  let p = path.trim().replace(/^\.\//, '');
  if (p === '.' || p === '') return '';
  if (p.startsWith('/')) p = p.replace(/^\/+/, '');
  if (p.includes('\\') || p.includes('\0')) throw new Error('Invalid path');
  const segs = p.split('/');
  for (const s of segs) {
    if (s === '..' || s === '.' || s === '') throw new Error(`Invalid path: ${path}`);
    if (s.toLowerCase() === '.git') throw new Error('The .git directory cannot be accessed');
  }
  return p;
}

function assertWritable(path: string, ctx: ToolContext) {
  if (ctx.protectedPatterns.some((g) => globToRegExp(g).test(path))) {
    throw new Error(`"${path}" is protected by the administrator and cannot be changed. Explain this to the user instead.`);
  }
}

const str = (v: unknown, name: string): string => {
  if (typeof v !== 'string') throw new Error(`"${name}" must be a string`);
  return v;
};
const optInt = (v: unknown): number | undefined => (typeof v === 'number' && Number.isFinite(v) ? Math.floor(v) : undefined);

function tree(paths: string[], root: string, depth: number): string {
  const prefix = root ? root + '/' : '';
  const lines = new Set<string>();
  for (const p of paths) {
    const rel = p.slice(prefix.length).split('/');
    for (let d = 1; d <= Math.min(depth, rel.length); d++) {
      const isFile = d === rel.length;
      lines.add(rel.slice(0, d).join('/') + (isFile ? '' : '/'));
    }
  }
  const sorted = [...lines].sort();
  if (sorted.length > 800) return sorted.slice(0, 800).join('\n') + `\n... (${sorted.length - 800} more entries; list a sub-folder)`;
  return sorted.join('\n') || '(empty)';
}

export async function executeTool(call: ToolCall, ctx: ToolContext): Promise<ToolOutcome> {
  const { ws } = ctx;
  const ok = (content: string): ToolOutcome => ({ tool_use_id: call.id, content });
  try {
    const i = call.input ?? {};
    switch (call.name) {
      case 'list_files': {
        const dir = normalizePath(i.path ?? '.');
        const depth = Math.max(1, Math.min(4, optInt(i.depth) ?? 2));
        const paths = ws.list(dir);
        if (dir && paths.length === 0) throw new Error(`Folder not found: ${dir}`);
        return ok(tree(paths, dir, depth));
      }
      case 'read_file': {
        const path = normalizePath(i.path);
        const text = ws.readText(path);
        if (text === null) throw new Error(`File not found: ${path}`);
        const lines = text.split('\n');
        const start = Math.max(1, optInt(i.start_line) ?? 1);
        const end = Math.min(lines.length, optInt(i.end_line) ?? Math.min(lines.length, start + 1499));
        const body = lines.slice(start - 1, end).map((l, idx) => `${String(start + idx).padStart(5)}  ${l}`).join('\n');
        const more = end < lines.length ? `\n... (${lines.length - end} more lines; use start_line=${end + 1})` : '';
        return ok(`${path} (lines ${start}-${end} of ${lines.length})\n${body}${more}`);
      }
      case 'search': {
        const pattern = str(i.pattern, 'pattern');
        let re: RegExp;
        try {
          re = new RegExp(pattern, 'i');
        } catch {
          throw new Error('Invalid regular expression');
        }
        const dir = i.path ? normalizePath(i.path) : '';
        const glob = typeof i.glob === 'string' && i.glob ? globToRegExp(i.glob) : null;
        const hits: string[] = [];
        for (const p of ws.list(dir)) {
          if (glob && !glob.test(p) && !glob.test(p.split('/').pop() ?? '')) continue;
          let text: string | null;
          try {
            text = ws.readText(p);
          } catch {
            continue;
          }
          if (text === null || text.length > 2_000_000) continue;
          const lines = text.split('\n');
          for (let n = 0; n < lines.length; n++) {
            if (re.test(lines[n])) {
              hits.push(`${p}:${n + 1}: ${lines[n].slice(0, 300)}`);
              if (hits.length >= 200) break;
            }
          }
          if (hits.length >= 200) break;
        }
        return ok(hits.length ? hits.join('\n') + (hits.length >= 200 ? '\n... (more matches; narrow the search)' : '') : 'No matches.');
      }
      case 'write_file': {
        const path = normalizePath(i.path);
        assertWritable(path, ctx);
        const content = str(i.content, 'content');
        const existed = ws.has(path);
        await ws.write(path, content);
        return ok(`${existed ? 'Updated' : 'Created'} ${path} (${content.split('\n').length} lines).`);
      }
      case 'edit_file': {
        const path = normalizePath(i.path);
        assertWritable(path, ctx);
        const oldText = str(i.old_text, 'old_text');
        const newText = str(i.new_text, 'new_text');
        const text = ws.readText(path);
        if (text === null) throw new Error(`File not found: ${path}`);
        if (oldText === '') throw new Error('old_text must not be empty');
        const first = text.indexOf(oldText);
        if (first < 0) throw new Error('old_text was not found in the file. Read the file again and copy the text exactly.');
        if (text.indexOf(oldText, first + 1) >= 0) throw new Error('old_text appears more than once. Include more surrounding lines so it is unique.');
        await ws.write(path, text.slice(0, first) + newText + text.slice(first + oldText.length));
        return ok(`Edited ${path}.`);
      }
      case 'delete_file': {
        const path = normalizePath(i.path);
        assertWritable(path, ctx);
        if (!ws.has(path)) throw new Error(`File not found: ${path}`);
        await ws.remove(path);
        return ok(`Deleted ${path}.`);
      }
      case 'run_command': {
        const command = str(i.command, 'command');
        const wc = await ctx.getSandbox();
        if (!wc) throw new Error('Commands are not available in this browser (use Chrome or Edge).');
        const timeout = Math.max(5, Math.min(600, optInt(i.timeout_seconds) ?? 120));
        const r = await runCommand(wc, command, { timeoutMs: timeout * 1000, onOutput: (c) => ctx.onCommandOutput?.(call.id, c) });
        const head = r.timedOut ? `Timed out after ${timeout}s.` : `Exit code: ${r.exitCode}`;
        return { tool_use_id: call.id, content: `${head}\n${r.output}\n(Note: files changed by commands are not saved. Use the edit tools to change files.)` };
      }
      case 'show_mock_preview': {
        const html = str(i.html, 'html');
        ctx.onMockPreview?.(html, typeof i.title === 'string' ? i.title : '');
        return ok('The mock preview is now shown to the user.');
      }
      default:
        throw new Error(`Unknown tool: ${call.name}`);
    }
  } catch (e) {
    return { tool_use_id: call.id, content: `Error: ${(e as Error).message}`, is_error: true };
  }
}

/** Tools that change files (used to decide when to save the working copy). */
export const WRITE_TOOLS = new Set(['write_file', 'edit_file', 'delete_file']);
export { IGNORED_DIRS };
