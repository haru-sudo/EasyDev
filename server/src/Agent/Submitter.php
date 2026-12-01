<?php

declare(strict_types=1);

namespace EasyDev\Agent;

use EasyDev\App;
use EasyDev\Claude\Conversation;
use EasyDev\Claude\PrWriter;
use EasyDev\GitHub\PathPolicy;
use EasyDev\Support\Clock;
use EasyDev\Support\Lang;

/** Commits a task's saved working copy to its branch and opens (or updates) the pull request. */
final class Submitter
{
    public function __construct(private App $app) {}

    /** Protected paths for a task. A brand-new app may write its own .easydev.yml. @param array<string,mixed> $task @param array<string,mixed> $repo */
    public static function policy(array $task, array $repo): PathPolicy
    {
        $patterns = PathPolicy::forRepository($repo['protected_paths'] ?? null)->protectedPatterns();
        if (($task['kind'] ?? 'change') === 'new_app') {
            $patterns = array_values(array_filter($patterns, static fn ($p) => $p !== '.easydev.yml'));
        }
        return new PathPolicy($patterns);
    }

    /**
     * @param array<string,mixed> $task
     * @param array<string,mixed> $repo
     * @param array<string,mixed> $requester the task owner
     * @param array<string,mixed> $actor who pressed submit (owner, admin, or the AI for auto runs)
     * @return array<string,mixed> updated task row
     */
    public function submit(array $task, array $repo, array $requester, array $actor, string $diff, string $screenshotUrl = '', string $note = ''): array
    {
        $db = $this->app->db();
        $rows = $db->all('SELECT path, content, deleted FROM file_snapshots WHERE task_id = ?', [$task['id']]);
        $files = [];
        foreach ($rows as $r) {
            $files[(string) $r['path']] = (int) $r['deleted'] === 1 ? null : (string) base64_decode((string) $r['content'], true);
        }
        if ($files === []) {
            throw new \InvalidArgumentException('There are no changes yet.');
        }
        $files = self::policy($task, $repo)->validateChangeSet($files);

        $inst = (int) $repo['installation_id'];
        $repos = $this->app->repos();
        $head = $repos->branchHead($inst, (string) $repo['owner'], (string) $repo['name'], (string) $task['branch']);
        $locale = (string) $requester['locale'];
        $isFirst = empty($task['pr_number']);
        $pr = null;
        if ($isFirst) {
            $pr = (new PrWriter($this->app->gateway(), $this->app->settings(), $this->app->usage()))->write($task, $requester, $this->conversationSummary((int) $task['id']), $diff);
            $message = $pr['title'];
        } else {
            $message = $note !== '' ? $note : ($locale === 'ja' ? '修正: ' : 'Update: ') . $task['title'];
        }
        $message .= "\n\nRequested-by: " . $requester['name'] . "\nVia: EasyDev task #" . $task['id'];
        $sha = $repos->commit($inst, (string) $repo['owner'], (string) $repo['name'], (string) $task['branch'], $head ?? (string) $task['base_sha'], $files, $message, $head !== null);

        $update = ['head_sha' => $sha, 'state' => 'submitted', 'updated_at' => Clock::now()];
        if ($isFirst) {
            $body = $this->prBody($pr['body'], $task, $requester, $screenshotUrl);
            $created = $this->app->pullRequests()->create($inst, (string) $repo['owner'], (string) $repo['name'], (string) $task['branch'], (string) $task['base_branch'], $pr['title'], $body);
            $update += ['pr_number' => (int) $created['number'], 'pr_url' => (string) $created['html_url'], 'pr_state' => 'open', 'title' => mb_substr($pr['title'], 0, 200)];
        }
        $db->update('tasks', $update, 'id = ?', [$task['id']]);
        $task = array_merge($task, $update);
        $db->insertIgnore('pr_events', ['task_id' => $task['id'], 'type' => 'submitted', 'actor' => $actor['name'], 'body' => $message, 'url' => $task['pr_url'], 'dedupe_key' => 'submit:' . $sha, 'created_at' => Clock::now()]);
        $count = (int) $db->value("SELECT COUNT(*) FROM pr_events WHERE task_id = ? AND type = 'submitted'", [$task['id']]);
        $this->app->notifier()->taskSubmitted($task, $count, $actor);
        try {
            $task = $this->app->statusSync()->sync($task);
        } catch (\Throwable $e) {
            error_log('[easydev] sync after submit failed: ' . $e->getMessage());
        }
        return $task;
    }

    private function conversationSummary(int $taskId): string
    {
        $parts = [];
        foreach ((new Conversation($this->app->db(), $taskId))->all() as $m) {
            foreach ($m['content'] as $b) {
                if (is_array($b) && ($b['type'] ?? '') === 'text' && trim((string) $b['text']) !== '') {
                    $parts[] = strtoupper($m['role']) . ': ' . mb_substr((string) $b['text'], 0, 2000);
                }
            }
        }
        $s = implode("\n\n", $parts);
        return mb_strlen($s) > 30000 ? mb_substr($s, -30000) : $s;
    }

    /** @param array<string,mixed> $task @param array<string,mixed> $requester */
    private function prBody(string $aiBody, array $task, array $requester, string $screenshotUrl): string
    {
        $loc = (string) $this->app->settings()->get('default_locale');
        $base = $this->app->baseUrl();
        $lines = [];
        if (($task['mode'] ?? 'chat') === 'auto') {
            $lines[] = '> ' . Lang::t($loc, 'pr.auto_note');
            $lines[] = '';
        }
        $lines = [...$lines, trim($aiBody), '', '---', '', '**' . Lang::t($loc, 'pr.requested_by') . ':** ' . $requester['name']];
        if (($task['mode'] ?? 'chat') === 'auto' || ($task['kind'] ?? '') === 'new_app') {
            $lines[] = '';
            $lines[] = '**' . Lang::t($loc, 'pr.original_request') . ':**';
            $lines[] = '';
            foreach (explode("\n", mb_substr((string) $task['request'], 0, 4000)) as $l) {
                $lines[] = '> ' . $l;
            }
        }
        if ($screenshotUrl !== '' && str_starts_with($screenshotUrl, $base . '/media/')) {
            $lines[] = '';
            $lines[] = '**' . Lang::t($loc, 'pr.preview') . ':**';
            $lines[] = '';
            $lines[] = '![preview](' . $screenshotUrl . ')';
        }
        $lines[] = '';
        $lines[] = '[' . Lang::t($loc, 'pr.open_task') . '](' . $base . '/tasks/' . $task['id'] . ')';
        $lines[] = '';
        $lines[] = '_' . Lang::t($loc, 'pr.footer') . '_';
        return implode("\n", $lines);
    }
}
