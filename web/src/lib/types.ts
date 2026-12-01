export type Role = 'admin' | 'member';
export type UserStatus = 'active' | 'pending' | 'disabled';

export interface User {
  id: number;
  name: string;
  email: string | null;
  avatarUrl: string | null;
  role: Role;
  status: UserStatus;
  locale: 'ja' | 'en';
  slackLinked: boolean;
  hasPassword: boolean;
  notifyPrefs: Record<string, boolean>;
  dailyTokenLimit: number | null;
  createdAt: number;
  lastLoginAt: number | null;
}

export interface Bootstrap {
  installed: boolean;
  csrf: string;
  siteName?: string;
  defaultLocale?: 'ja' | 'en';
  user?: User | null;
  providers?: { id: number; type: string; name: string }[];
  features?: { claude: boolean; github: boolean; slack: boolean };
  webcontainerApiKey?: string | null;
  sourceUrl?: string;
  loginError?: string | null;
  requirements?: Record<string, boolean>;
  defaultSqlitePath?: string;
}

export type DisplayStatus = 'drafting' | 'waiting_review' | 'in_review' | 'changes_requested' | 'approved' | 'merged' | 'closed';

export interface TaskSummary {
  id: number;
  title: string;
  repository: string | null;
  repositoryId: number;
  state: 'drafting' | 'submitted' | 'closed';
  status: DisplayStatus;
  prNumber: number | null;
  prUrl: string | null;
  prState: string | null;
  reviewState: string | null;
  checksState: 'running' | 'success' | 'failure' | 'neutral' | null;
  branch: string;
  mode: 'chat' | 'auto';
  kind: 'change' | 'new_app';
  autoState: 'queued' | 'running' | 'done' | 'failed' | null;
  autoError: string | null;
  autoSteps: number;
  createdAt: number;
  updatedAt: number;
  userName?: string;
}

export interface AppRequest {
  id: number;
  title: string;
  details: { purpose?: string; users?: string; features?: string; platform?: string; notes?: string };
  spec: string | null;
  suggestedRepoName: string | null;
  status: 'pending' | 'approved' | 'rejected' | 'building' | 'done';
  adminNote: string | null;
  repositoryId: number | null;
  taskId: number | null;
  task: TaskSummary | null;
  userName: string | null;
  createdAt: number;
  updatedAt: number;
}

export interface Repository {
  id: number;
  owner: string;
  name: string;
  installationId: number;
  baseBranch: string;
  description: string | null;
  guidance: string | null;
  protectedPaths: string[];
  previewConfig: string | null;
  enabled: boolean;
}

export type ContentBlock =
  | { type: 'text'; text: string }
  | { type: 'tool_use'; id: string; name: string; input: Record<string, unknown> }
  | { type: 'tool_result'; tool_use_id: string; content: string; is_error?: boolean }
  | { type: 'thinking'; thinking: string; signature?: string }
  | { type: string; [k: string]: unknown };

export interface ChatMessage {
  id: number;
  role: 'user' | 'assistant';
  content: ContentBlock[];
  createdAt: number;
  /** Set when someone other than the requester typed it (the admin team continuing the chat). */
  author?: { name: string; admin: boolean } | null;
}

export interface PrEvent {
  type: string;
  actor: string | null;
  body: string | null;
  url: string | null;
  path: string | null;
  created_at: number;
}

export interface TaskDetail {
  task: TaskSummary & { request: string; baseSha: string; baseBranch: string; userName: string; isOwner: boolean; canEdit: boolean };
  viewer?: { name: string; admin: boolean };
  repository: Repository;
  messages: ChatMessage[];
  pendingToolUseIds: string[];
  files: { path: string; content: string | null; deleted: boolean }[];
  events: PrEvent[];
  usage: { usedToday: number; limit: number };
}
