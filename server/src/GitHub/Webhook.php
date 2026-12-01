<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

/** Verifies and routes GitHub App webhook deliveries to StatusSync. */
final class Webhook
{
    public function __construct(private StatusSync $sync) {}

    public static function verify(string $secret, string $payload, ?string $signature): bool
    {
        if ($secret === '' || $signature === null || !str_starts_with($signature, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $payload, $secret), $signature);
    }

    /** @param array<string,mixed> $payload @return int number of tasks synced */
    public function handle(string $event, array $payload): int
    {
        $owner = (string) ($payload['repository']['owner']['login'] ?? '');
        $name = (string) ($payload['repository']['name'] ?? '');
        if ($owner === '' || $name === '') {
            return 0;
        }
        $tasks = [];
        switch ($event) {
            case 'pull_request':
            case 'pull_request_review':
            case 'pull_request_review_comment':
                $tasks = $this->sync->tasksForPr($owner, $name, (int) ($payload['pull_request']['number'] ?? 0));
                break;
            case 'issue_comment':
                if (isset($payload['issue']['pull_request'])) {
                    $tasks = $this->sync->tasksForPr($owner, $name, (int) ($payload['issue']['number'] ?? 0));
                }
                break;
            case 'check_suite':
                $sha = (string) ($payload['check_suite']['head_sha'] ?? '');
                $tasks = $sha !== '' ? $this->sync->tasksForSha($owner, $name, $sha) : [];
                break;
            case 'check_run':
                $sha = (string) ($payload['check_run']['head_sha'] ?? '');
                $tasks = $sha !== '' ? $this->sync->tasksForSha($owner, $name, $sha) : [];
                break;
            case 'status':
                $sha = (string) ($payload['sha'] ?? '');
                $tasks = $sha !== '' ? $this->sync->tasksForSha($owner, $name, $sha) : [];
                break;
        }
        foreach ($tasks as $task) {
            $this->sync->sync($task);
        }
        return count($tasks);
    }
}
