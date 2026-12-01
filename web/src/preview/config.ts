import { load as loadYaml } from 'js-yaml';
import type { Workspace } from '../sandbox/workspace';

export type PreviewType = 'web' | 'static' | 'slack-bot' | 'mock';

export interface PreviewConfig {
  source: 'repository' | 'admin' | 'auto';
  setup: string | null;
  type: PreviewType;
  command: string | null;
  /** null = use whichever port the app opens first */
  port: number | null;
  env: Record<string, string>;
  seed: string | null;
  build: string | null;
  dir: string;
  eventsPath: string;
}

interface RawConfig {
  setup?: unknown;
  preview?: {
    type?: unknown;
    command?: unknown;
    port?: unknown;
    env?: unknown;
    seed?: unknown;
    build?: unknown;
    dir?: unknown;
    events_path?: unknown;
  };
}

const s = (v: unknown): string | null => (typeof v === 'string' && v.trim() ? v.trim() : null);

export function parseConfig(text: string, source: PreviewConfig['source']): PreviewConfig {
  const raw = (loadYaml(text) ?? {}) as RawConfig;
  if (typeof raw !== 'object') throw new Error('Preview config must be a YAML mapping');
  const p = raw.preview ?? {};
  const type = (['web', 'static', 'slack-bot', 'mock'] as const).find((t) => t === p.type) ?? 'web';
  const env: Record<string, string> = {};
  if (p.env && typeof p.env === 'object') {
    for (const [k, v] of Object.entries(p.env as Record<string, unknown>)) if (/^[A-Z_][A-Z0-9_]*$/i.test(k)) env[k] = String(v);
  }
  return {
    source,
    setup: s(raw.setup),
    type,
    command: s(p.command),
    port: typeof p.port === 'number' ? p.port : type === 'web' ? null : 3000,
    env,
    seed: s(p.seed),
    build: s(p.build),
    dir: s(p.dir) ?? '.',
    eventsPath: s(p.events_path) ?? '/slack/events',
  };
}

/** Guess a preview setup from package.json when nobody configured one. */
export function autodetect(ws: Workspace): PreviewConfig {
  const base: PreviewConfig = { source: 'auto', setup: null, type: 'mock', command: null, port: null, env: {}, seed: null, build: null, dir: '.', eventsPath: '/slack/events' };
  let pkg: { scripts?: Record<string, string>; dependencies?: Record<string, string>; devDependencies?: Record<string, string> } | null = null;
  try {
    const t = ws.readText('package.json');
    pkg = t ? JSON.parse(t) : null;
  } catch {
    pkg = null;
  }
  if (pkg) {
    const deps = { ...pkg.dependencies, ...pkg.devDependencies };
    const scripts = pkg.scripts ?? {};
    base.setup = ws.has('package-lock.json') ? 'npm ci || npm install' : 'npm install';
    if (deps['@slack/bolt']) {
      return { ...base, type: 'slack-bot', port: 3000, command: scripts.start ? 'npm start' : scripts.dev ? 'npm run dev' : 'node .' };
    }
    if (scripts.dev) return { ...base, type: 'web', command: 'npm run dev', env: { DEMO_MODE: '1' } };
    if (scripts.start) return { ...base, type: 'web', command: 'npm start', env: { DEMO_MODE: '1' } };
    if (scripts.build && ws.has('index.html')) return { ...base, type: 'static', port: 3000, build: 'npm run build', dir: 'dist' };
  }
  if (ws.has('index.html')) return { ...base, setup: null, type: 'static', port: 3000, dir: '.' };
  return base;
}

export function resolveConfig(ws: Workspace, adminConfig: string | null): { config: PreviewConfig; error: string | null } {
  try {
    const repoFile = ws.readText('.easydev.yml') ?? ws.readText('.easydev.yaml');
    if (repoFile) return { config: parseConfig(repoFile, 'repository'), error: null };
    if (adminConfig && adminConfig.trim()) return { config: parseConfig(adminConfig, 'admin'), error: null };
  } catch (e) {
    return { config: autodetect(ws), error: (e as Error).message };
  }
  return { config: autodetect(ws), error: null };
}
