<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\GitHub\StatusMapper;
use PHPUnit\Framework\TestCase;

final class StatusMapperTest extends TestCase
{
    private static function review(string $login, string $state, string $at): array
    {
        return ['user' => ['login' => $login], 'state' => $state, 'submitted_at' => $at];
    }

    public function testLatestDecisiveReviewWins(): void
    {
        $reviews = [
            self::review('alice', 'CHANGES_REQUESTED', '2026-01-01T00:00:00Z'),
            self::review('alice', 'COMMENTED', '2026-01-02T00:00:00Z'),
            self::review('alice', 'APPROVED', '2026-01-03T00:00:00Z'),
        ];
        $this->assertSame('approved', StatusMapper::reviewState($reviews));
    }

    public function testAnyChangesRequestedBlocksApproval(): void
    {
        $reviews = [self::review('alice', 'APPROVED', '2026-01-01T00:00:00Z'), self::review('bob', 'CHANGES_REQUESTED', '2026-01-02T00:00:00Z')];
        $this->assertSame('changes_requested', StatusMapper::reviewState($reviews));
    }

    public function testCommentOnlyAndBotIgnored(): void
    {
        $this->assertSame('commented', StatusMapper::reviewState([self::review('alice', 'COMMENTED', '2026-01-01T00:00:00Z')]));
        $this->assertNull(StatusMapper::reviewState([self::review('easydev[bot]', 'COMMENTED', '2026-01-01T00:00:00Z')], 'easydev[bot]'));
        $this->assertNull(StatusMapper::reviewState([]));
    }

    public function testDismissedClearsDecision(): void
    {
        $reviews = [self::review('alice', 'CHANGES_REQUESTED', '2026-01-01T00:00:00Z'), self::review('alice', 'DISMISSED', '2026-01-02T00:00:00Z')];
        $this->assertSame('commented', StatusMapper::reviewState($reviews));
    }

    public function testChecks(): void
    {
        $this->assertNull(StatusMapper::checksState([]));
        $this->assertSame('running', StatusMapper::checksState([['status' => 'in_progress'], ['status' => 'completed', 'conclusion' => 'success']]));
        $this->assertSame('failure', StatusMapper::checksState([['status' => 'completed', 'conclusion' => 'failure'], ['status' => 'in_progress']]));
        $this->assertSame('success', StatusMapper::checksState([['status' => 'completed', 'conclusion' => 'skipped']], ['total_count' => 1, 'state' => 'success']));
    }

    public function testPrStateAndDisplay(): void
    {
        $this->assertSame('merged', StatusMapper::prState(['state' => 'closed', 'merged' => true]));
        $this->assertSame('closed', StatusMapper::prState(['state' => 'closed', 'merged' => false]));
        $this->assertSame('draft', StatusMapper::prState(['state' => 'open', 'draft' => true]));
        $base = ['pr_number' => 3, 'pr_state' => 'open', 'review_state' => null];
        $this->assertSame('drafting', StatusMapper::displayStatus(['pr_number' => null]));
        $this->assertSame('waiting_review', StatusMapper::displayStatus($base));
        $this->assertSame('approved', StatusMapper::displayStatus(['review_state' => 'approved'] + $base));
        $this->assertSame('merged', StatusMapper::displayStatus(['pr_state' => 'merged', 'review_state' => 'approved'] + $base));
    }
}
