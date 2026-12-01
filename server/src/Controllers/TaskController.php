<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Agent\AutoRunner;
use EasyDev\Agent\Submitter;
use EasyDev\Auth\Users;
use EasyDev\Claude\Conversation;
use EasyDev\Claude\Relay;
use EasyDev\GitHub\PathPolicy;
use EasyDev\GitHub\StatusMapper;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;
use EasyDev\Http\StreamedResponse;
use EasyDev\Support\Clock;
use EasyDev\Support\Config;

final class TaskController extends Controller
{
    public const MAX_MEDIA_BYTES = 3_000_000;

    // ---- Repositories visible to members --------------------------------------

    public function repositories(Request $req): Response
    {
        $this->requireUser();
        $rows = $this->app->db()->all('SELECT * FROM repositories WHERE enabled = 1 ORDER BY owner, name');
        return Response::json(['repositories' => array_map(static fn ($r) => [
            'id' => (int) $r['id'],
            'owner' => $r['owner'],
            'name' => $r['name'],
            'description' => $r['description'],
            'baseBranch' => $r['base_branch'],
        ], $rows)]);
    }

    // ---- Tasks ----------------------------------------------------------------

    /** @param array<string,mixed> $t @return array<string,mixed> */
    public static function taskSummary(array $t): array
    {
        return [
            'id' => (int) $t['id'],
            'title' => $t['title'],
            'repository' => isset($t['owner']) ? $t['owner'] . '/' . $t['repo_name'] : null,
            'repositoryId' => (int) $t['repository_id'],
            'state' => $t['state'],
            'status' => StatusMapper::displayStatus($t),
            'prNumber' => $t['pr_number'] !== null ? (int) $t['pr_number'] : null,
            'prUrl' => $t['pr_url'],
            'prState' => $t['pr_state'],
            'reviewState' => $t['review_state'],
            'checksState' => $t['checks_state'],
            'branch' => $t['branch'],
            'mode' => $t['mode'] ?? 'chat',
            'kind' => $t['kind'] ?? 'change',
            'autoState' => $t['auto_state'] ?? null,
            'autoError' => $t['auto_error'] ?? null,
            'autoSteps' => (int) ($t['auto_steps'] ?? 0),
            'createdAt' => (int) $t['created_at'],
            'updatedAt' => (int) $t['updated_at'],
        ];
    }

    public function list(Request $req): Response
    {
        $u = $this->requireUser();
        $rows = $this->app->db()->all('SELECT t.*, r.owner, r.name AS repo_name FROM tasks t JOIN repositories r ON r.id = t.repository_id WHERE t.user_id = ? ORDER BY t.updated_at DESC', [$u['id']]);
        return Response::json(['tasks' => array_map([self::class, 'taskSummary'], $rows)]);
    }

    public function create(Request $req): Response
    {
        $u = $this->requireUser();
        $repo = $this->app->db()->one('SELECT * FROM repositories WHERE id = ? AND enabled = 1', [(int) $req->input('repositoryId')]) ?? throw HttpException::notFound('Repository not found');
        $request = self::str($req->input('request'), 8000);
        if (mb_strlen($request) < 4) {
            throw HttpException::badRequest('Please describe what you want to change.', 'empty_request');
        }
        if (!$this->app->usage()->allowed($u)) {
            throw new HttpException(429, 'usage_limit', 'You reached today\'s AI usage limit. Please try again tomorrow.');
        }
        $mode = $req->input('mode') === 'auto' ? 'auto' : 'chat';
        $id = $this->createTask($u, $repo, $request, $mode, 'change');
        if ($mode === 'auto') {
            $this->app->gateway(); // fail now if Claude is not configured
            $response = Response::json(['id' => $id]);
            $this->startAuto($id, $response);
        }
        return Response::json(['id' => $id]);
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $repo */
    public function createTask(array $user, array $repo, string $request, string $mode, string $kind, ?string $title = null): int
    {
        $sha = $this->app->repos()->branchHead((int) $repo['installation_id'], (string) $repo['owner'], (string) $repo['name'], (string) $repo['base_branch'])
            ?? throw HttpException::badRequest('The base branch was not found on GitHub. A new repository needs at least one commit (create it with a README).', 'branch_missing');
        $title ??= self::titleFrom($request);
        $now = Clock::now();
        $id = $this->app->db()->insert('tasks', [
            'user_id' => $user['id'],
            'repository_id' => $repo['id'],
            'title' => mb_substr($title, 0, 200),
            'request' => $request,
            'base_branch' => $repo['base_branch'],
            'base_sha' => $sha,
            'branch' => 'pending',
            'state' => 'drafting',
            'mode' => $mode,
            'kind' => $kind,
            'auto_state' => $mode === 'auto' ? AutoRunner::QUEUED : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $branch = sprintf('easydev/%d-%s', $id, self::slug($title));
        $this->app->db()->update('tasks', ['branch' => $branch], 'id = ?', [$id]);
        return $id;
    }

    /** Send the response now and keep working on the task where the host allows it. */
    public function startAuto(int $taskId, Response $response): void
    {
        \EasyDev\Auth\Session::close();
        $app = $this->app;
        $response->send();
        AutoRunner::continueInBackground(static function () use ($app, $taskId): void {
            (new AutoRunner($app))->runTask($taskId, 240);
        });
        exit;
    }

    /** Move an auto task forward (called by the task page while it is open). */
    public function advance(Request $req): Response
    {
        [$task, $repo] = $this->loadTask($req);
        if (($task['mode'] ?? 'chat') === 'auto' && in_array($task['auto_state'], [AutoRunner::QUEUED, AutoRunner::RUNNING], true)) {
            \EasyDev\Auth\Session::close();
            @set_time_limit(120);
            ignore_user_abort(true);
            (new AutoRunner($this->app))->runTask((int) $task['id'], 25);
            $task = $this->app->db()->one('SELECT * FROM tasks WHERE id = ?', [$task['id']]);
        }
        return Response::json(['task' => self::taskSummary($task + ['owner' => $repo['owner'], 'repo_name' => $repo['name']])]);
    }

    /** Administrators can re-queue a failed auto task. */
    public function retryAuto(Request $req): Response
    {
        [$task] = $this->loadTask($req);
        $this->requireAdmin();
        if (($task['mode'] ?? 'chat') !== 'auto' || $task['auto_state'] !== AutoRunner::FAILED) {
            throw HttpException::badRequest('This task is not a failed automatic run.');
        }
        $this->app->db()->update('tasks', ['auto_state' => AutoRunner::QUEUED, 'auto_error' => null, 'auto_steps' => 0, 'auto_lease_until' => null], 'id = ?', [$task['id']]);
        return Response::json(['ok' => true]);
    }

    public function show(Request $req): Response
    {
        [$task, $repo, $user] = $this->loadTask($req);
        $conv = new Conversation($this->app->db(), (int) $task['id']);
        $files = $this->app->db()->all('SELECT path, content, deleted FROM file_snapshots WHERE task_id = ? ORDER BY path', [$task['id']]);
        $events = $this->app->db()->all('SELECT type, actor, body, url, path, created_at FROM pr_events WHERE task_id = ? ORDER BY created_at, id', [$task['id']]);
        $owner = $this->app->users()->find((int) $task['user_id']);
        $usage = $this->app->usage();
        // Messages typed by someone other than the requester (the admin team continuing the chat) show who wrote them.
        $authors = [];
        foreach ($conv->otherSpeakers((int) $task['user_id']) as $id) {
            $u = $this->app->users()->find($id);
            $authors[$id] = ['name' => (string) ($u['name'] ?? '?'), 'admin' => ($u['role'] ?? '') === Users::ROLE_ADMIN];
        }
        return Response::json([
            'task' => self::taskSummary($task + ['owner' => $repo['owner'], 'repo_name' => $repo['name']]) + [
                'request' => $task['request'],
                'baseSha' => $task['base_sha'],
                'baseBranch' => $task['base_branch'],
                'userName' => $owner['name'] ?? '',
                'isOwner' => (int) $task['user_id'] === (int) $user['id'],
                'canEdit' => (int) $task['user_id'] === (int) $user['id'] || $user['role'] === Users::ROLE_ADMIN,
            ],
            'repository' => AdminController::repoAdminView($repo),
            'messages' => array_map(static fn ($m) => ['id' => $m['id'], 'role' => $m['role'], 'content' => Conversation::fixEmptyObjects($m['content']), 'createdAt' => $m['created_at'], 'author' => $authors[$m['user_id'] ?? 0] ?? null], $conv->all()),
            'viewer' => ['name' => (string) $user['name'], 'admin' => $user['role'] === Users::ROLE_ADMIN],
            'pendingToolUseIds' => $conv->pendingToolUseIds(),
            'files' => array_map(static fn ($f) => ['path' => $f['path'], 'content' => $f['content'], 'deleted' => (int) $f['deleted'] === 1], $files),
            'events' => array_map(static fn ($e) => $e + ['created_at' => (int) $e['created_at']], $events),
            'usage' => ['usedToday' => $usage->usedToday((int) $user['id']), 'limit' => $usage->dailyLimit($user)],
        ]);
    }

    /** Proxies the repository archive at the task's base commit, so the browser never sees a GitHub token. */
    public function archive(Request $req): Response
    {
        [$task, $repo] = $this->loadTask($req);
        \EasyDev\Auth\Session::close();
        $repos = $this->app->repos();
        return new StreamedResponse(static function () use ($repos, $repo, $task): void {
            @set_time_limit(300);
            $repos->streamTarball((int) $repo['installation_id'], (string) $repo['owner'], (string) $repo['name'], (string) $task['base_sha'], static function (string $chunk): void {
                echo $chunk;
                flush();
            });
        }, [
            'Content-Type' => 'application/gzip',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Saves the browser's working copy (all touched files) so work survives a closed tab. */
    public function saveFiles(Request $req): Response
    {
        [$task] = $this->loadTask($req);
        $files = $req->input('files');
        if (!is_array($files) || count($files) > PathPolicy::MAX_FILES) {
            throw HttpException::badRequest('Invalid file list');
        }
        $policy = new PathPolicy([]);
        $db = $this->app->db();
        $db->transaction(function () use ($db, $files, $policy, $task): void {
            $db->run('DELETE FROM file_snapshots WHERE task_id = ?', [$task['id']]);
            $total = 0;
            foreach ($files as $f) {
                $path = $policy->normalize((string) ($f['path'] ?? ''));
                $deleted = !empty($f['deleted']);
                $content = $deleted ? null : (string) ($f['content'] ?? '');
                $total += strlen((string) $content);
                if ($total > PathPolicy::MAX_TOTAL_BYTES * 1.4) {
                    throw HttpException::badRequest('Too many changes in one task', 'too_large');
                }
                $db->insert('file_snapshots', ['task_id' => $task['id'], 'path' => $path, 'content' => $content, 'deleted' => $deleted ? 1 : 0, 'updated_at' => Clock::now()]);
            }
        });
        $db->update('tasks', ['updated_at' => Clock::now()], 'id = ?', [$task['id']]);
        return Response::json(['ok' => true]);
    }

    /** One model call, streamed as Server-Sent Events. */
    public function turn(Request $req): Response
    {
        [$task, $repo, $user] = $this->loadTask($req);
        if ($task['state'] === 'closed') {
            throw HttpException::badRequest('This task is closed.', 'task_closed');
        }
        if (in_array($task['auto_state'] ?? null, [AutoRunner::QUEUED, AutoRunner::RUNNING], true)) {
            throw new HttpException(409, 'busy', 'The AI is still preparing the proposal.');
        }
        if (!$this->app->usage()->allowed($user)) {
            throw new HttpException(429, 'usage_limit', 'You reached today\'s AI usage limit. Please try again tomorrow.');
        }
        $gateway = $this->app->gateway();
        $lock = $this->acquireLock((int) $task['id']);
        $conv = new Conversation($this->app->db(), (int) $task['id']);
        $kind = (string) $req->input('kind', 'user');
        $last = $conv->last();
        if ($kind === 'user') {
            $text = self::str($req->input('text'), 20000);
            if ($text === '') {
                throw HttpException::badRequest('Message is empty');
            }
            if ($conv->pendingToolUseIds() !== []) {
                throw HttpException::badRequest('The assistant is still waiting for tool results.', 'tool_results_pending');
            }
            if ($last !== null && $last['role'] === 'user') {
                throw HttpException::badRequest('Previous message has no reply yet; retry it first.', 'retry_needed');
            }
            $conv->append('user', [['type' => 'text', 'text' => $text]], (int) $user['id']);
        } elseif ($kind === 'tool_results') {
            $results = $req->input('results');
            try {
                $blocks = $conv->toolResultBlocks(is_array($results) ? $results : []);
            } catch (\InvalidArgumentException $e) {
                throw HttpException::badRequest($e->getMessage(), 'tool_results_mismatch');
            }
            $note = self::str($req->input('note'), 4000);
            if ($note !== '') {
                $blocks[] = ['type' => 'text', 'text' => $note];
            }
            $conv->append('user', $blocks);
        } elseif ($kind === 'retry') {
            if ($last === null || $last['role'] !== 'user') {
                throw HttpException::badRequest('Nothing to retry', 'nothing_to_retry');
            }
        } else {
            throw HttpException::badRequest('Unknown turn kind');
        }
        $this->app->db()->update('tasks', ['updated_at' => Clock::now()], 'id = ?', [$task['id']]);

        $relay = new Relay($gateway, $this->app->settings(), $this->app->usage(), $this->app->users());
        $protected = Submitter::policy($task, $repo)->protectedPatterns();
        $canRun = (bool) $req->input('canRunCommands', true);
        // A member continuing an automatic proposal by chat switches the task to chat mode.
        if (($task['mode'] ?? 'chat') === 'auto') {
            $this->app->db()->update('tasks', ['mode' => 'chat'], 'id = ?', [$task['id']]);
            $task['mode'] = 'chat';
        }
        \EasyDev\Auth\Session::close();

        return new StreamedResponse(static function () use ($relay, $task, $repo, $user, $conv, $protected, $canRun, $lock): void {
            @set_time_limit(0);
            ignore_user_abort(true);
            $emit = static function (string $event, array $data): void {
                echo "event: $event\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                @ob_flush();
                flush();
            };
            echo ':' . str_repeat(' ', 2048) . "\n\n"; // defeat proxy buffering
            flush();
            try {
                $relay->run($task, $repo, $user, $conv, $protected, $canRun, $emit);
            } catch (\Throwable $e) {
                error_log('[easydev] model call failed: ' . $e->getMessage());
                $emit('error', ['message' => self::friendlyApiError($e), 'retry' => true]);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'Content-Encoding' => 'identity',
        ]);
    }

    public function uploadMedia(Request $req): Response
    {
        [$task] = $this->loadTask($req);
        $dataUrl = (string) $req->input('dataUrl', '');
        if (!preg_match('#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw HttpException::badRequest('Only PNG, JPEG or WebP images are allowed', 'bad_image');
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || strlen($bin) > self::MAX_MEDIA_BYTES || @getimagesizefromstring($bin) === false) {
            throw HttpException::badRequest('Image is too large or broken (max 3 MB)', 'bad_image');
        }
        $token = bin2hex(random_bytes(16));
        $this->app->db()->insert('media', ['token' => $token, 'task_id' => $task['id'], 'mime' => $m[1], 'data' => $bin, 'created_at' => Clock::now()]);
        return Response::json(['token' => $token, 'url' => $this->app->baseUrl() . '/media/' . $token]);
    }

    public function media(Request $req): Response
    {
        $row = $this->app->db()->one('SELECT mime, data FROM media WHERE token = ?', [$req->param('token')]) ?? throw HttpException::notFound();
        return new Response(200, (string) $row['data'], [
            'Content-Type' => (string) $row['mime'],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /** Commit the working copy to the task branch and open (or update) the pull request. */
    public function submit(Request $req): Response
    {
        [$task, $repo, $user] = $this->loadTask($req);
        if ($task['state'] === 'closed') {
            throw HttpException::badRequest('This task is closed.', 'task_closed');
        }
        $lock = $this->acquireLock((int) $task['id']);
        try {
            return $this->doSubmit($req, $task, $repo, $user);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param array<string,mixed> $task @param array<string,mixed> $repo @param array<string,mixed> $actor */
    private function doSubmit(Request $req, array $task, array $repo, array $actor): Response
    {
        $requester = $this->app->users()->find((int) $task['user_id']) ?? $actor;
        try {
            $task = (new Submitter($this->app))->submit($task, $repo, $requester, $actor, self::str($req->input('diff'), 200000), self::str($req->input('screenshotUrl'), 500), self::str($req->input('note'), 500));
        } catch (\InvalidArgumentException $e) {
            throw HttpException::badRequest($e->getMessage(), 'invalid_changes');
        }
        return Response::json(['task' => self::taskSummary($task + ['owner' => $repo['owner'], 'repo_name' => $repo['name']])]);
    }

    public function sync(Request $req): Response
    {
        [$task, $repo] = $this->loadTask($req);
        $task = $this->app->statusSync()->sync($task);
        return Response::json(['task' => self::taskSummary($task + ['owner' => $repo['owner'], 'repo_name' => $repo['name']])]);
    }

    public function close(Request $req): Response
    {
        [$task] = $this->loadTask($req);
        if (!empty($task['pr_number']) && in_array($task['pr_state'], ['open', 'draft'], true)) {
            throw HttpException::badRequest('This change is under review. Ask an administrator to close the pull request on GitHub.', 'pr_open');
        }
        $this->app->db()->update('tasks', ['state' => 'closed', 'updated_at' => Clock::now()], 'id = ?', [$task['id']]);
        return Response::json(['ok' => true]);
    }

    // ---- helpers ----------------------------------------------------------------

    /** @return array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>} */
    private function loadTask(Request $req): array
    {
        $user = $this->requireUser();
        $task = $this->app->db()->one('SELECT * FROM tasks WHERE id = ?', [$req->intParam('id')]) ?? throw HttpException::notFound();
        // Requesters work on their own tasks; administrators may view and take over any task.
        $isOwner = (int) $task['user_id'] === (int) $user['id'];
        if (!$isOwner && $user['role'] !== Users::ROLE_ADMIN) {
            throw HttpException::notFound();
        }
        $repo = $this->app->db()->one('SELECT * FROM repositories WHERE id = ?', [$task['repository_id']]) ?? throw HttpException::notFound();
        return [$task, $repo, $user];
    }

    /** @return resource */
    private function acquireLock(int $taskId)
    {
        $dir = Config::storageDir() . '/locks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $fh = fopen("$dir/task-$taskId.lock", 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            throw new HttpException(409, 'busy', 'The assistant is already working on this task. Please wait.');
        }
        return $fh;
    }

    public static function titleFrom(string $request): string
    {
        $first = trim((string) strtok($request, "\n"));
        return mb_strlen($first) > 80 ? mb_substr($first, 0, 78) . '…' : $first;
    }

    public static function slug(string $title): string
    {
        $ascii = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $title));
        $ascii = trim($ascii, '-');
        return $ascii !== '' ? substr($ascii, 0, 30) : 'change';
    }

    private static function friendlyApiError(\Throwable $e): string
    {
        $cls = (new \ReflectionClass($e))->getShortName();
        return match (true) {
            str_contains($cls, 'RateLimit') => 'rate_limited',
            str_contains($cls, 'Overloaded') || str_contains($cls, 'InternalServer') => 'overloaded',
            str_contains($cls, 'Authentication') || str_contains($cls, 'PermissionDenied') => 'auth_failed',
            str_contains($cls, 'Connection') || str_contains($cls, 'Timeout') => 'connection',
            default => 'failed',
        };
    }
}
