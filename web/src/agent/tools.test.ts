import { describe, expect, it } from 'vitest';
import { Workspace } from '../sandbox/workspace';
import { parseTar } from '../sandbox/tar';
import { executeTool, globToRegExp, normalizePath } from './tools';
import { autodetect, parseConfig } from '../preview/config';

const enc = new TextEncoder();

function ws(files: Record<string, string>) {
  const w = new Workspace();
  w.load(Object.entries(files).map(([path, c]) => ({ path, data: enc.encode(c) })));
  return w;
}

const ctx = (w: Workspace) => ({ ws: w, protectedPatterns: ['.github/workflows/**', '**/.env'], getSandbox: async () => null });

describe('paths', () => {
  it('rejects traversal and .git', () => {
    for (const bad of ['../x', 'a/../b', '.git/config', 'a\\b']) expect(() => normalizePath(bad)).toThrow();
    expect(normalizePath('./src/a.ts')).toBe('src/a.ts');
    expect(normalizePath('.')).toBe('');
  });
  it('matches globs like the server', () => {
    expect(globToRegExp('**/.env').test('.env')).toBe(true);
    expect(globToRegExp('**/.env').test('app/.env')).toBe(true);
    expect(globToRegExp('src/*.ts').test('src/a/b.ts')).toBe(false);
  });
});

describe('tools', () => {
  it('edits a unique snippet and tracks the change', async () => {
    const w = ws({ 'index.html': '<h1>Hello</h1>\n<p>x</p>\n' });
    const r = await executeTool({ id: '1', name: 'edit_file', input: { path: 'index.html', old_text: 'Hello', new_text: 'こんにちは' } }, ctx(w));
    expect(r.is_error).toBeUndefined();
    expect(w.readText('index.html')).toContain('こんにちは');
    expect(w.changes().map((c) => c.kind)).toEqual(['modified']);
    expect(w.unifiedDiff()).toContain('+<h1>こんにちは</h1>');
  });
  it('refuses ambiguous edits, protected files and invalid input', async () => {
    const w = ws({ 'a.txt': 'x x', '.github/workflows/ci.yml': 'on: push' });
    expect((await executeTool({ id: '1', name: 'edit_file', input: { path: 'a.txt', old_text: 'x', new_text: 'y' } }, ctx(w))).is_error).toBe(true);
    expect((await executeTool({ id: '2', name: 'write_file', input: { path: '.github/workflows/ci.yml', content: '' } }, ctx(w))).is_error).toBe(true);
    expect((await executeTool({ id: '3', name: 'write_file', input: { path: 'b.txt' } }, ctx(w))).is_error).toBe(true);
    expect((await executeTool({ id: '4', name: 'run_command', input: { command: 'npm test' } }, ctx(w))).content).toMatch(/not available/);
  });
  it('reads with line numbers and searches', async () => {
    const w = ws({ 'src/a.ts': 'const a = 1;\nconst b = 2;\n', 'node_modules/x/index.js': 'const a = 1;' });
    expect((await executeTool({ id: '1', name: 'read_file', input: { path: 'src/a.ts', start_line: 2 } }, ctx(w))).content).toContain('    2  const b = 2;');
    const s = await executeTool({ id: '2', name: 'search', input: { pattern: 'const a' } }, ctx(w));
    expect(s.content).toBe('src/a.ts:1: const a = 1;');
  });
  it('undo restores and keeps reverted files touched', async () => {
    const w = ws({ 'a.txt': 'one' });
    const cp = w.checkpoint();
    await w.write('a.txt', 'two');
    await w.write('b.txt', 'new');
    await w.restore(cp);
    expect(w.readText('a.txt')).toBe('one');
    expect(w.has('b.txt')).toBe(false);
    expect(w.changes()).toEqual([]);
    expect(w.snapshotPayload().map((f) => f.path).sort()).toEqual(['a.txt', 'b.txt']);
  });
});

describe('tar', () => {
  it('parses ustar files and strips the top folder', () => {
    const header = new Uint8Array(512);
    const put = (s: string, off: number) => header.set(enc.encode(s), off);
    put('repo-abc/hello.txt', 0);
    put('0000644\0', 100);
    put('00000000005\0', 124);
    put('        ', 148);
    header[156] = '0'.charCodeAt(0);
    put('ustar\0', 257);
    const body = new Uint8Array(512);
    body.set(enc.encode('hello'));
    const tar = new Uint8Array([...header, ...body, ...new Uint8Array(1024)]);
    const entries = parseTar(tar);
    expect(entries).toHaveLength(1);
    expect(entries[0].path).toBe('hello.txt');
    expect(new TextDecoder().decode(entries[0].data)).toBe('hello');
  });
});

describe('preview config', () => {
  it('parses .easydev.yml', () => {
    const c = parseConfig('setup: npm ci\npreview:\n  type: slack-bot\n  command: npm start\n  env:\n    FOO: 1\n', 'repository');
    expect(c).toMatchObject({ type: 'slack-bot', command: 'npm start', setup: 'npm ci', port: 3000, env: { FOO: '1' } });
  });
  it('auto-detects Bolt bots and dev servers', () => {
    expect(autodetect(ws({ 'package.json': JSON.stringify({ dependencies: { '@slack/bolt': '4' }, scripts: { start: 'node app.js' } }) })).type).toBe('slack-bot');
    const web = autodetect(ws({ 'package.json': JSON.stringify({ scripts: { dev: 'vite' } }), 'package-lock.json': '{}' }));
    expect(web).toMatchObject({ type: 'web', command: 'npm run dev', port: null, setup: 'npm ci || npm install' });
    expect(autodetect(ws({ 'index.html': '<p>' })).type).toBe('static');
    expect(autodetect(ws({ 'main.py': 'print()' })).type).toBe('mock');
  });
});
