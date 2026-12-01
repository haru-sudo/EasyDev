import type { WebContainer, WebContainerProcess } from '@webcontainer/api';
import { runCommand, spawnLongRunning, writeSandboxFile } from '../sandbox/webcontainer';
import type { PreviewConfig } from './config';
import slackMock from './scripts/slack-mock.cjs?raw';
import slackIntercept from './scripts/slack-intercept.cjs?raw';
import staticServer from './scripts/static-server.cjs?raw';

export const MOCK_PORT = 3999;
const enc = new TextEncoder();

export type PreviewPhase = 'idle' | 'installing' | 'seeding' | 'building' | 'starting' | 'ready' | 'error';

export interface PreviewState {
  phase: PreviewPhase;
  url: string | null;
  mockUrl: string | null;
  log: string;
  error: string | null;
}

/** Starts and stops the preview processes inside the WebContainer. */
export class PreviewRunner {
  private procs: WebContainerProcess[] = [];
  private installedFor: string | null = null;
  private ports = new Map<number, string>();
  private waiters = new Map<number, ((url: string) => void)[]>();
  private listening = false;
  state: PreviewState = { phase: 'idle', url: null, mockUrl: null, log: '', error: null };

  constructor(private wc: WebContainer, private onChange: (s: PreviewState) => void) {}

  private set(patch: Partial<PreviewState>) {
    this.state = { ...this.state, ...patch };
    this.onChange(this.state);
  }

  private log(s: string) {
    const log = (this.state.log + s).slice(-40000);
    this.set({ log });
  }

  private listen() {
    if (this.listening) return;
    this.listening = true;
    this.wc.on('server-ready', (port, url) => {
      this.ports.set(port, url);
      (this.waiters.get(port) ?? []).forEach((w) => w(url));
      this.waiters.delete(port);
    });
    this.wc.on('port', (port, type, url) => {
      if (type === 'close') this.ports.delete(port);
      else this.ports.set(port, url);
    });
  }

  /** port null = the first port other than the Slack mock */
  private waitForPort(port: number | null, timeoutMs = 180000): Promise<string> {
    if (port === null) {
      for (const [p, u] of this.ports) if (p !== MOCK_PORT) return Promise.resolve(u);
      return new Promise((resolve, reject) => {
        const t = setTimeout(() => reject(new Error('The app did not start a web server.')), timeoutMs);
        const off = this.wc.on('server-ready', (p, u) => {
          if (p === MOCK_PORT) return;
          clearTimeout(t);
          off();
          resolve(u);
        });
      });
    }
    const known = this.ports.get(port);
    if (known) return Promise.resolve(known);
    return new Promise((resolve, reject) => {
      const t = setTimeout(() => reject(new Error(`The app did not start listening on port ${port}.`)), timeoutMs);
      const list = this.waiters.get(port) ?? [];
      list.push((u) => {
        clearTimeout(t);
        resolve(u);
      });
      this.waiters.set(port, list);
    });
  }

  async stop() {
    for (const p of this.procs) p.kill();
    this.procs = [];
    this.ports.clear();
    this.set({ phase: 'idle', url: null, mockUrl: null });
  }

  /** @param depsKey changes when package.json / lockfile change, to re-run the install step */
  async start(cfg: PreviewConfig, depsKey: string) {
    this.listen();
    await this.stop();
    this.set({ log: '', error: null });
    try {
      await writeSandboxFile(this.wc, '.easydev/slack-mock.cjs', enc.encode(slackMock));
      await writeSandboxFile(this.wc, '.easydev/slack-intercept.cjs', enc.encode(slackIntercept));
      await writeSandboxFile(this.wc, '.easydev/static-server.cjs', enc.encode(staticServer));

      if (cfg.setup && this.installedFor !== depsKey) {
        this.set({ phase: 'installing' });
        this.log(`$ ${cfg.setup}\n`);
        const r = await runCommand(this.wc, cfg.setup, { timeoutMs: 600000, onOutput: (c) => this.log(c) });
        if (r.exitCode !== 0) throw new Error('setup_failed');
        this.installedFor = depsKey;
      }
      const port = cfg.port ?? 3000;
      const env: Record<string, string> = { ...(cfg.port !== null || cfg.type !== 'web' ? { PORT: String(port) } : {}), ...cfg.env };
      if (cfg.seed) {
        this.set({ phase: 'seeding' });
        this.log(`\n$ ${cfg.seed}\n`);
        const r = await runCommand(this.wc, cfg.seed, { timeoutMs: 300000, env, onOutput: (c) => this.log(c) });
        if (r.exitCode !== 0) throw new Error('seed_failed');
      }
      if (cfg.type === 'static') {
        if (cfg.build) {
          this.set({ phase: 'building' });
          this.log(`\n$ ${cfg.build}\n`);
          const r = await runCommand(this.wc, cfg.build, { timeoutMs: 600000, env, onOutput: (c) => this.log(c) });
          if (r.exitCode !== 0) throw new Error('build_failed');
        }
        this.set({ phase: 'starting' });
        this.procs.push(await spawnLongRunning(this.wc, `node .easydev/static-server.cjs ${JSON.stringify(cfg.dir)} ${port}`, env, (c) => this.log(c)));
        this.set({ phase: 'ready', url: await this.waitForPort(port) });
        return;
      }
      if (cfg.type === 'slack-bot') {
        this.set({ phase: 'starting' });
        const mockEnv = { MOCK_PORT: String(MOCK_PORT), BOT_URL: `http://localhost:${port}${cfg.eventsPath}`, SLACK_SIGNING_SECRET: 'easydev-mock-signing-secret' };
        this.procs.push(await spawnLongRunning(this.wc, 'node .easydev/slack-mock.cjs', mockEnv, (c) => this.log(c)));
        const mockUrl = await this.waitForPort(MOCK_PORT, 30000);
        const botEnv = {
          ...env,
          SLACK_BOT_TOKEN: 'xoxb-easydev-mock',
          SLACK_SIGNING_SECRET: 'easydev-mock-signing-secret',
          SLACK_APP_TOKEN: '',
          SOCKET_MODE: 'false',
          EASYDEV_SLACK_API_URL: `http://localhost:${MOCK_PORT}/api/`,
          NODE_OPTIONS: '--require ./.easydev/slack-intercept.cjs',
        };
        this.log(`\n$ ${cfg.command ?? 'npm start'}\n`);
        this.procs.push(await spawnLongRunning(this.wc, cfg.command ?? 'npm start', botEnv, (c) => this.log(c)));
        await this.waitForPort(port);
        this.set({ phase: 'ready', mockUrl, url: null });
        return;
      }
      // web
      this.set({ phase: 'starting' });
      this.log(`\n$ ${cfg.command ?? 'npm run dev'}\n`);
      this.procs.push(await spawnLongRunning(this.wc, cfg.command ?? 'npm run dev', env, (c) => this.log(c)));
      this.set({ phase: 'ready', url: await this.waitForPort(cfg.port) });
    } catch (e) {
      this.set({ phase: 'error', error: (e as Error).message });
    }
  }
}
