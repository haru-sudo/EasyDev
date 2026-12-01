<?php

declare(strict_types=1);

namespace EasyDev\Agent;

use EasyDev\App;
use EasyDev\Claude\Conversation;
use EasyDev\Claude\Relay;
use EasyDev\Support\Clock;
use EasyDev\Support\Lang;

/**
 * Runs "auto" tasks on the server, one model call at a time, so it fits shared hosting:
 * a step is short, state lives in the database, and any request (the page polling,
 * cron, or the request that created the task) can continue where the last one stopped.
 */
final class AutoRunner
{
    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';
    public const MAX_STEPS = 40;
    public const LEASE_SECONDS = 240;

    public function __construct(private App $app) {}

    /** Run steps for one task until it finishes or the time budget is used. Returns the task's auto_state. */
    public function runTask(int $taskId, int $budgetSeconds = 50): ?string
    {
        $deadline = time() + $budgetSeconds;
        if (!$this->claim($taskId)) {
            return $this->state($taskId);
        }
        try {
            do {
                $state = $this->step($taskId);
            } while ($state === self::RUNNING && time() < $deadline);
        } catch (\Throwable $e) {
            error_log('[easydev] auto task ' . $taskId . ' failed: ' . $e->getMessage());
            $this->fail($taskId, self::friendly($e));
            $state = self::FAILED;
        } finally {
            $this->app->db()->update('tasks', ['auto_lease_until' => null], 'id = ?', [$taskId]);
        }
        return $state;
    }

    /** Work through queued tasks (cron / background). */
    public function runPending(int $budgetSeconds = 50): int
    {
        $deadline = time() + $budgetSeconds;
        $n = 0;
        $rows = $this->app->db()->all("SELECT id FROM tasks WHERE mode = 'auto' AND auto_state IN ('queued','running') AND (auto_lease_until IS NULL OR auto_lease_until < ?) ORDER BY updated_at LIMIT 10", [Clock::now()]);
        foreach ($rows as $r) {
            if (time() >= $deadline) {
                break;
            }
            $this->runTask((int) $r['id'], max(5, $deadline - time()));
            $n++;
        }
        return $n;
    }

    /** Atomically take the lease so two requests never run the same task. */
    private function claim(int $taskId): bool
    {
        $now = Clock::now();
        return $this->app->db()->run(
            "UPDATE tasks SET auto_lease_until = ?, auto_state = 'running' WHERE id = ? AND mode = 'auto' AND auto_state IN ('queued','running') AND (auto_lease_until IS NULL OR auto_lease_until < ?)",
            [$now + self::LEASE_SECONDS, $taskId, $now],
        )->rowCount() > 0;
    }

    private function state(int $taskId): ?string
    {
        $v = $this->app->db()->value('SELECT auto_state FROM tasks WHERE id = ?', [$taskId]);
        return $v === null ? null : (string) $v;
    }

    /** One model call plus its tool calls. */
    public function step(int $taskId): string
    {
        $db = $this->app->db();
        $task = $db->one('SELECT * FROM tasks WHERE id = ?', [$taskId]);
        $repo = $db->one('SELECT * FROM repositories WHERE id = ?', [$task['repository_id']]);
        $user = $this->app->users()->find((int) $task['user_id']);
        if ($task === null || $repo === null || $user === null) {
            throw new \RuntimeException('Task data is missing');
        }
        if ((int) $task['auto_steps'] >= self::MAX_STEPS) {
            return $this->finish($task, $repo, $user, true);
        }
        if (!$this->app->usage()->allowed($user)) {
            $this->fail($taskId, Lang::t((string) $user['locale'], 'status.usage_limit'));
            return self::FAILED;
        }

        $ws = new ServerWorkspace($db, $task, $repo, $this->app->repos());
        $ws->ensure();
        $conv = new Conversation($db, $taskId);
        $last = $conv->last();
        if ($last === null) {
            $conv->append('user', [['type' => 'text', 'text' => (string) $task['request']]]);
        } elseif ($last['role'] === 'assistant') {
            $pending = $conv->pendingToolUseIds();
            if ($pending === []) {
                return $this->finish($task, $repo, $user, false);
            }
            $tools = new ServerTools($ws, Submitter::policy($task, $repo));
            $results = [];
            foreach ($last['content'] as $b) {
                if (is_array($b) && ($b['type'] ?? '') === 'tool_use') {
                    $r = $tools->execute($b);
                    unset($r['wrote']);
                    $results[] = $r;
                }
            }
            $conv->append('user', $conv->toolResultBlocks($results));
        }

        $relay = new Relay($this->app->gateway(), $this->app->settings(), $this->app->usage(), $this->app->users());
        $final = $relay->run($task, $repo, $user, $conv, Submitter::policy($task, $repo)->protectedPatterns(), false, static function (): void {
        });
        $db->update('tasks', ['auto_steps' => (int) $task['auto_steps'] + 1, 'updated_at' => Clock::now()], 'id = ?', [$taskId]);

        $stop = (string) ($final['stop_reason'] ?? '');
        if ($stop === 'refusal') {
            $this->fail($taskId, 'refusal');
            return self::FAILED;
        }
        $hasTools = false;
        foreach ((array) ($final['content'] ?? []) as $b) {
            if (($b['type'] ?? '') === 'tool_use') {
                $hasTools = true;
            }
        }
        if ($hasTools) {
            return self::RUNNING;
        }
        if ($stop === 'max_tokens') {
            // Ask it to wrap up on the next step.
            $conv->append('user', [['type' => 'text', 'text' => 'Please continue and finish.']]);
            return self::RUNNING;
        }
        return $this->finish($db->one('SELECT * FROM tasks WHERE id = ?', [$taskId]), $repo, $user, false);
    }

    /** @param array<string,mixed> $task @param array<string,mixed> $repo @param array<string,mixed> $user */
    private function finish(array $task, array $repo, array $user, bool $outOfSteps): string
    {
        $db = $this->app->db();
        $ws = new ServerWorkspace($db, $task, $repo, $this->app->repos());
        $loc = (string) $user['locale'];
        if (!$ws->hasChanges()) {
            $db->update('tasks', ['auto_state' => self::DONE, 'auto_error' => $outOfSteps ? 'max_steps' : 'no_changes', 'updated_at' => Clock::now()], 'id = ?', [$task['id']]);
            $this->app->notifier()->autoFinished($task, Lang::t($loc, 'notify.auto_nochange', ['title' => (string) $task['title']]));
            return self::DONE;
        }
        $bot = ['name' => 'EasyDev AI'];
        $task = (new Submitter($this->app))->submit($task, $repo, $user, $bot, $ws->diffSummary());
        $db->update('tasks', ['auto_state' => self::DONE, 'auto_error' => $outOfSteps ? 'max_steps' : null, 'updated_at' => Clock::now()], 'id = ?', [$task['id']]);
        ServerWorkspace::remove((int) $task['id']);
        return self::DONE;
    }

    private function fail(int $taskId, string $reason): void
    {
        $db = $this->app->db();
        $db->update('tasks', ['auto_state' => self::FAILED, 'auto_error' => mb_substr($reason, 0, 500), 'updated_at' => Clock::now()], 'id = ?', [$taskId]);
        $task = $db->one('SELECT * FROM tasks WHERE id = ?', [$taskId]);
        $user = $task ? $this->app->users()->find((int) $task['user_id']) : null;
        if ($task && $user) {
            $this->app->notifier()->autoFinished($task, Lang::t((string) $user['locale'], 'notify.auto_failed', ['title' => (string) $task['title'], 'reason' => $reason]), true);
        }
    }

    private static function friendly(\Throwable $e): string
    {
        $cls = (new \ReflectionClass($e))->getShortName();
        return match (true) {
            str_contains($cls, 'RateLimit'), str_contains($cls, 'Overloaded') => 'overloaded',
            str_contains($cls, 'Authentication') => 'auth_failed',
            $e instanceof \InvalidArgumentException => $e->getMessage(),
            default => 'failed',
        };
    }

    /**
     * Keep working after the HTTP response has been sent, where the host allows it
     * (PHP-FPM / LiteSpeed). Elsewhere the task page and cron move the task forward.
     */
    public static function continueInBackground(callable $work): void
    {
        ignore_user_abort(true);
        @set_time_limit(300);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            return;
        }
        $work();
    }
}
