<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

use EasyDev\Db\Database;
use EasyDev\Slack\Notifier;
use EasyDev\Support\Clock;

/**
 * Pulls the current PR / review / check state from GitHub into a task, records the
 * review timeline and fires notifications on status transitions. Webhooks and cron
 * both call this, so delivery is idempotent.
 */
class StatusSync
{
    public function __construct(
        private Database $db,
        private PullRequests $prs,
        private ?Notifier $notifier,
        private ?string $botLogin = null,
    ) {}

    /** @param array<string,mixed> $task @return array<string,mixed> updated task */
    public function sync(array $task): array
    {
        if (empty($task['pr_number'])) {
            return $task;
        }
        $repo = $this->db->one('SELECT * FROM repositories WHERE id = ?', [$task['repository_id']]);
        if ($repo === null) {
            return $task;
        }
        $inst = (int) $repo['installation_id'];
        $owner = (string) $repo['owner'];
        $name = (string) $repo['name'];
        $num = (int) $task['pr_number'];

        $pr = $this->prs->get($inst, $owner, $name, $num);
        $reviews = $this->prs->reviews($inst, $owner, $name, $num);
        $headSha = (string) ($pr['head']['sha'] ?? $task['head_sha'] ?? '');
        $checks = $headSha !== '' ? StatusMapper::checksState(
            $this->prs->checkRuns($inst, $owner, $name, $headSha),
            $this->prs->combinedStatus($inst, $owner, $name, $headSha),
        ) : null;

        $this->recordTimeline($task, $reviews, $inst, $owner, $name, $num);

        $before = StatusMapper::displayStatus($task);
        $beforeChecks = $task['checks_state'];
        $update = [
            'pr_state' => StatusMapper::prState($pr),
            'review_state' => StatusMapper::reviewState($reviews, $this->botLogin),
            'checks_state' => $checks,
            'head_sha' => $headSha ?: null,
            'pr_url' => (string) ($pr['html_url'] ?? $task['pr_url']),
        ];
        if (in_array($update['pr_state'], ['merged', 'closed'], true)) {
            $update['state'] = 'closed';
        }
        $changed = false;
        foreach ($update as $k => $v) {
            if (($task[$k] ?? null) != $v) {
                $changed = true;
            }
        }
        if ($changed) {
            $update['updated_at'] = Clock::now();
            $this->db->update('tasks', $update, 'id = ?', [$task['id']]);
            $task = array_merge($task, $update);
        }
        $after = StatusMapper::displayStatus($task);

        if ($this->notifier !== null) {
            if ($after !== $before) {
                $this->notifier->taskStatusChanged($task, $after, $this->latestReviewBody($reviews, $after));
            }
            if ($checks === 'failure' && $beforeChecks !== 'failure') {
                $this->notifier->taskChecksFailed($task);
            }
        }
        return $task;
    }

    /** Find tasks for a repository + PR number (webhooks). @return list<array<string,mixed>> */
    public function tasksForPr(string $owner, string $name, int $number): array
    {
        return $this->db->all(
            'SELECT t.* FROM tasks t JOIN repositories r ON r.id = t.repository_id WHERE LOWER(r.owner) = LOWER(?) AND LOWER(r.name) = LOWER(?) AND t.pr_number = ?',
            [$owner, $name, $number],
        );
    }

    /** @return list<array<string,mixed>> */
    public function tasksForSha(string $owner, string $name, string $sha): array
    {
        return $this->db->all(
            'SELECT t.* FROM tasks t JOIN repositories r ON r.id = t.repository_id WHERE LOWER(r.owner) = LOWER(?) AND LOWER(r.name) = LOWER(?) AND t.head_sha = ?',
            [$owner, $name, $sha],
        );
    }

    /** @return list<array<string,mixed>> open tasks to re-sync from cron */
    public function openTasks(int $limit = 50): array
    {
        return $this->db->all("SELECT * FROM tasks WHERE pr_number IS NOT NULL AND (pr_state IS NULL OR pr_state IN ('open','draft')) ORDER BY updated_at LIMIT $limit");
    }

    /** @param array<string,mixed> $task @param list<array<string,mixed>> $reviews */
    private function recordTimeline(array $task, array $reviews, int $inst, string $owner, string $name, int $num): void
    {
        $tid = (int) $task['id'];
        foreach ($reviews as $r) {
            $state = strtoupper((string) ($r['state'] ?? ''));
            if ($state === 'PENDING' || ($this->botLogin !== null && ($r['user']['login'] ?? '') === $this->botLogin)) {
                continue;
            }
            $this->event($tid, 'review_' . strtolower($state), $r['user']['login'] ?? null, (string) ($r['body'] ?? ''), $r['html_url'] ?? null, null, 'gh:review:' . $r['id'], $r['submitted_at'] ?? null);
        }
        foreach ($this->prs->reviewComments($inst, $owner, $name, $num) as $c) {
            if ($this->botLogin !== null && ($c['user']['login'] ?? '') === $this->botLogin) {
                continue;
            }
            $this->event($tid, 'review_comment', $c['user']['login'] ?? null, (string) ($c['body'] ?? ''), $c['html_url'] ?? null, $c['path'] ?? null, 'gh:rc:' . $c['id'], $c['created_at'] ?? null);
        }
        foreach ($this->prs->issueComments($inst, $owner, $name, $num) as $c) {
            if ($this->botLogin !== null && ($c['user']['login'] ?? '') === $this->botLogin) {
                continue;
            }
            $this->event($tid, 'comment', $c['user']['login'] ?? null, (string) ($c['body'] ?? ''), $c['html_url'] ?? null, null, 'gh:ic:' . $c['id'], $c['created_at'] ?? null);
        }
    }

    private function event(int $taskId, string $type, ?string $actor, string $body, ?string $url, ?string $path, string $key, ?string $at): void
    {
        $this->db->insertIgnore('pr_events', [
            'task_id' => $taskId,
            'type' => $type,
            'actor' => $actor,
            'body' => mb_substr($body, 0, 20000),
            'url' => $url,
            'path' => $path,
            'dedupe_key' => $key,
            'created_at' => $at ? (int) strtotime($at) : Clock::now(),
        ]);
    }

    /** @param list<array<string,mixed>> $reviews */
    private function latestReviewBody(array $reviews, string $status): ?string
    {
        $want = match ($status) {
            StatusMapper::CHANGES_REQUESTED => 'CHANGES_REQUESTED',
            StatusMapper::APPROVED => 'APPROVED',
            StatusMapper::IN_REVIEW => 'COMMENTED',
            default => null,
        };
        if ($want === null) {
            return null;
        }
        $body = null;
        foreach ($reviews as $r) {
            if (strtoupper((string) ($r['state'] ?? '')) === $want && trim((string) ($r['body'] ?? '')) !== '') {
                $body = (string) $r['body'];
            }
        }
        return $body;
    }
}
