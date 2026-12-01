/* Sample data for the GitHub Pages demo (fictional team). */
import type { ContentBlock } from '../lib/types';

export interface DemoTask {
  id: number;
  title: string;
  request: string;
  mode: 'chat' | 'auto';
  kind: 'change' | 'new_app';
  state: 'drafting' | 'submitted' | 'closed';
  prNumber: number | null;
  prState: string | null;
  reviewState: string | null;
  checksState: string | null;
  autoState: string | null;
  autoSteps: number;
  submittedAt: number | null;
  createdAt: number;
  updatedAt: number;
  userId: number;
  messages: { id: number; role: 'user' | 'assistant'; content: ContentBlock[]; createdAt: number }[];
  files: Record<string, string | null>;
  events: { type: string; actor: string | null; body: string | null; url: string | null; path: string | null; created_at: number }[];
}

export interface DemoRequest {
  id: number;
  userId: number;
  title: string;
  details: Record<string, string>;
  spec: string | null;
  suggestedRepoName: string | null;
  status: string;
  adminNote: string | null;
  repositoryId: number | null;
  taskId: number | null;
  createdAt: number;
  updatedAt: number;
}

export interface DemoState {
  version: number;
  lang: string;
  nextId: number;
  tasks: DemoTask[];
  requests: DemoRequest[];
}

const now = () => Math.floor(Date.now() / 1000);

/** Picks the Japanese or English sample text. */
export const tr = (lang: string, ja: string, en: string) => (lang.startsWith('ja') ? ja : en);

export function seed(lang: string): DemoState {
  const t = now();
  const L = (ja: string, en: string) => tr(lang, ja, en);
  return {
    version: 2,
    lang,
    nextId: 100,
    tasks: [
      {
        id: 1,
        title: L('メンバー一覧に担当を表示する', 'Show each member\'s team in the member list'),
        request: L('メンバー一覧で、名前の横に担当を表示してほしい', 'Please show each member\'s team next to their name'),
        mode: 'chat',
        kind: 'change',
        state: 'closed',
        prNumber: 12,
        prState: 'merged',
        reviewState: 'approved',
        checksState: 'success',
        autoState: null,
        autoSteps: 0,
        submittedAt: t - 86400 * 3,
        createdAt: t - 86400 * 3,
        updatedAt: t - 86400 * 2,
        userId: 2,
        messages: [
          { id: 1, role: 'user', content: [{ type: 'text', text: L('メンバー一覧で、名前の横に担当を表示してほしい', 'Please show each member\'s team next to their name') }], createdAt: t - 86400 * 3 },
          { id: 2, role: 'assistant', content: [{ type: 'text', text: L('`server.js` のメンバー一覧で、名前の横に担当を表示するようにしました。プレビューで確認してください。', 'The member list in `server.js` now shows each member\'s team next to their name. Check it in the preview.') }], createdAt: t - 86400 * 3 },
        ],
        files: {},
        events: [
          { type: 'submitted', actor: L('デモユーザー', 'Demo user'), body: null, url: null, path: null, created_at: t - 86400 * 3 },
          { type: 'review_approved', actor: 'leader', body: L('見やすくなりました！', 'Much easier to read!'), url: null, path: null, created_at: t - 86400 * 2 },
        ],
      },
      {
        id: 2,
        title: L('お知らせに説明会の日を追加', 'Add the info session day to the news'),
        request: L('お知らせに「説明会は毎週金曜日」と書き足してほしい', 'Please add "Info session every Friday" to the news'),
        mode: 'auto',
        kind: 'change',
        state: 'submitted',
        prNumber: 15,
        prState: 'open',
        reviewState: 'changes_requested',
        checksState: 'success',
        autoState: 'done',
        autoSteps: 4,
        submittedAt: t - 3600 * 5,
        createdAt: t - 3600 * 6,
        updatedAt: t - 3600,
        userId: 2,
        messages: [
          { id: 3, role: 'user', content: [{ type: 'text', text: L('お知らせに「説明会は毎週金曜日」と書き足してほしい', 'Please add "Info session every Friday" to the news') }], createdAt: t - 3600 * 6 },
          { id: 4, role: 'assistant', content: [{ type: 'tool_use', id: 'd1', name: 'read_file', input: { path: 'public/index.html' } }], createdAt: t - 3600 * 6 },
          { id: 5, role: 'user', content: [{ type: 'tool_result', tool_use_id: 'd1', content: 'public/index.html (lines 1-22 of 22)' }], createdAt: t - 3600 * 6 },
          { id: 6, role: 'assistant', content: [{ type: 'tool_use', id: 'd2', name: 'edit_file', input: { path: 'public/index.html' } }], createdAt: t - 3600 * 6 },
          { id: 7, role: 'user', content: [{ type: 'tool_result', tool_use_id: 'd2', content: 'Edited public/index.html.' }], createdAt: t - 3600 * 6 },
          { id: 8, role: 'assistant', content: [{ type: 'text', text: L('お知らせの下に「説明会は毎週金曜日です」を追加しました。\n\n前提: 時間は書かれていなかったので、曜日だけにしています。', 'I added "Info session every Friday" under the news.\n\nAssumption: no time was given, so I only wrote the day.') }], createdAt: t - 3600 * 6 },
        ],
        files: { 'public/index.html': '@@notice' },
        events: [
          { type: 'submitted', actor: 'EasyDev AI', body: null, url: null, path: null, created_at: t - 3600 * 5 },
          { type: 'review_changes_requested', actor: 'leader', body: L('時間も「16時から」と書いてください。', 'Please also say it starts at 4 pm.'), url: null, path: null, created_at: t - 3600 },
        ],
      },
    ],
    requests: [
      {
        id: 1,
        userId: 2,
        title: L('備品の貸し出し記録', 'Equipment lending log'),
        details: { purpose: L('貸し出し用のノートPCやプロジェクターを誰が借りているか分からなくなる', 'We lose track of who has borrowed the shared laptops and projector'), users: L('メンバー全員。返却確認は備品担当', 'All members; the equipment manager confirms returns'), features: L('・借りる／返すボタン\n・今だれが何を借りているか一覧', '- Borrow / return buttons\n- List of who has what right now'), platform: 'web' },
        spec: L('## 目的\n共用の備品を誰が借りているかを一目で分かるようにする\n\n## 機能（最初の版）\n- 備品の一覧と、今借りている人の表示\n- 「借りる」「返す」ボタン\n\n## 作り方の提案\nNode.js の小さな Web アプリ（デモデータ付き）\n\n## 確認したいこと\n- 貸し出し期限は必要か', '## Purpose\nSee at a glance who has borrowed shared equipment\n\n## Features (first version)\n- Equipment list with the current borrower\n- Borrow / Return buttons\n\n## Suggested stack\nA small Node.js web app with demo data\n\n## Open questions\n- Do loans need a due date?'),
        suggestedRepoName: 'equipment-lending',
        status: 'pending',
        adminNote: null,
        repositoryId: null,
        taskId: null,
        createdAt: t - 7200,
        updatedAt: t - 7200,
      },
    ],
  };
}
