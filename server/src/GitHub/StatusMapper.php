<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

/** Turns raw GitHub PR / review / check data into the simple statuses shown to members. */
final class StatusMapper
{
    public const DRAFTING = 'drafting';
    public const WAITING = 'waiting_review';
    public const IN_REVIEW = 'in_review';
    public const CHANGES_REQUESTED = 'changes_requested';
    public const APPROVED = 'approved';
    public const MERGED = 'merged';
    public const CLOSED = 'closed';

    /** @param array<string,mixed> $pr */
    public static function prState(array $pr): string
    {
        if (!empty($pr['merged']) || !empty($pr['merged_at'])) {
            return 'merged';
        }
        if (($pr['state'] ?? '') === 'closed') {
            return 'closed';
        }
        return !empty($pr['draft']) ? 'draft' : 'open';
    }

    /**
     * Latest decisive review per reviewer wins (COMMENTED does not override APPROVED/CHANGES_REQUESTED).
     * @param list<array<string,mixed>> $reviews
     * @param string|null $botLogin reviews by our own bot are ignored
     */
    public static function reviewState(array $reviews, ?string $botLogin = null): ?string
    {
        $latest = [];
        $anyActivity = false;
        usort($reviews, static fn ($a, $b) => strcmp((string) ($a['submitted_at'] ?? ''), (string) ($b['submitted_at'] ?? '')));
        foreach ($reviews as $r) {
            $login = (string) ($r['user']['login'] ?? '');
            if ($botLogin !== null && $login === $botLogin) {
                continue;
            }
            $state = strtoupper((string) ($r['state'] ?? ''));
            if ($state === 'PENDING') {
                continue;
            }
            $anyActivity = true;
            if (in_array($state, ['APPROVED', 'CHANGES_REQUESTED'], true)) {
                $latest[$login] = $state;
            } elseif ($state === 'DISMISSED') {
                unset($latest[$login]);
            }
        }
        if (in_array('CHANGES_REQUESTED', $latest, true)) {
            return 'changes_requested';
        }
        if (in_array('APPROVED', $latest, true)) {
            return 'approved';
        }
        return $anyActivity ? 'commented' : null;
    }

    /**
     * @param list<array<string,mixed>> $checkRuns
     * @param array<string,mixed>|null $combined commit status API result
     */
    public static function checksState(array $checkRuns, ?array $combined = null): ?string
    {
        $states = [];
        foreach ($checkRuns as $run) {
            if (($run['status'] ?? '') !== 'completed') {
                $states[] = 'running';
                continue;
            }
            $states[] = match ((string) ($run['conclusion'] ?? '')) {
                'success', 'neutral', 'skipped' => 'success',
                'cancelled', 'stale' => 'neutral',
                default => 'failure',
            };
        }
        if ($combined !== null && (int) ($combined['total_count'] ?? 0) > 0) {
            $states[] = match ((string) ($combined['state'] ?? '')) {
                'success' => 'success',
                'pending' => 'running',
                default => 'failure',
            };
        }
        if ($states === []) {
            return null;
        }
        if (in_array('failure', $states, true)) {
            return 'failure';
        }
        if (in_array('running', $states, true)) {
            return 'running';
        }
        return 'success';
    }

    /** @param array<string,mixed> $task */
    public static function displayStatus(array $task): string
    {
        if (empty($task['pr_number'])) {
            return self::DRAFTING;
        }
        return match (true) {
            $task['pr_state'] === 'merged' => self::MERGED,
            $task['pr_state'] === 'closed' => self::CLOSED,
            $task['review_state'] === 'changes_requested' => self::CHANGES_REQUESTED,
            $task['review_state'] === 'approved' => self::APPROVED,
            $task['review_state'] === 'commented' => self::IN_REVIEW,
            default => self::WAITING,
        };
    }
}
