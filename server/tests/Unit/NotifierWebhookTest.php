<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\Auth\Users;
use EasyDev\GitHub\PullRequests;
use EasyDev\GitHub\StatusSync;
use EasyDev\GitHub\Webhook;
use EasyDev\Slack\ManifestBuilder;
use EasyDev\Slack\Notifier;
use EasyDev\Slack\SlackClient;
use EasyDev\Tests\Support\FakeHttp;
use EasyDev\Tests\Support\TestDb;
use PHPUnit\Framework\TestCase;

final class NotifierWebhookTest extends TestCase
{
    public function testWebhookSignature(): void
    {
        $body = '{"a":1}';
        $sig = 'sha256=' . hash_hmac('sha256', $body, 's3cret');
        $this->assertTrue(Webhook::verify('s3cret', $body, $sig));
        $this->assertFalse(Webhook::verify('s3cret', $body . ' ', $sig));
        $this->assertFalse(Webhook::verify('', $body, $sig));
        $this->assertFalse(Webhook::verify('s3cret', $body, null));
    }

    public function testSyncDetectsApprovalAndNotifiesOnce(): void
    {
        $db = TestDb::create();
        $uid = TestDb::user($db, ['slack_user_id' => 'U1']);
        $repoId = $db->insert('repositories', ['owner' => 'org', 'name' => 'site', 'installation_id' => 1, 'base_branch' => 'main', 'enabled' => 1, 'created_at' => time()]);
        $taskId = $db->insert('tasks', ['user_id' => $uid, 'repository_id' => $repoId, 'title' => 'Blue button', 'request' => 'r', 'base_branch' => 'main', 'base_sha' => 'abc', 'branch' => 'easydev/1-x', 'state' => 'submitted', 'pr_number' => 9, 'pr_state' => 'open', 'head_sha' => 'h1', 'created_at' => time(), 'updated_at' => time()]);

        $prs = new class extends PullRequests {
            public array $reviews = [];
            public function __construct() {}
            public function get(int $inst, string $owner, string $repo, int $number): array { return ['state' => 'open', 'merged' => false, 'head' => ['sha' => 'h1'], 'html_url' => 'https://github.com/org/site/pull/9']; }
            public function reviews(int $inst, string $owner, string $repo, int $number): array { return $this->reviews; }
            public function reviewComments(int $inst, string $owner, string $repo, int $number): array { return []; }
            public function issueComments(int $inst, string $owner, string $repo, int $number): array { return [['id' => 5, 'user' => ['login' => 'org-bot[bot]'], 'body' => 'ignored', 'created_at' => '2026-01-01T00:00:00Z']]; }
            public function checkRuns(int $inst, string $owner, string $repo, string $sha): array { return [['status' => 'completed', 'conclusion' => 'success']]; }
            public function combinedStatus(int $inst, string $owner, string $repo, string $sha): ?array { return null; }
        };
        $http = new FakeHttp();
        $http->on('POST', 'https://slack.com/api/conversations.open', 200, ['ok' => true, 'channel' => ['id' => 'D1']]);
        $http->on('POST', 'https://slack.com/api/chat.postMessage', 200, ['ok' => true]);
        $notifier = new Notifier($db, new Users($db), new SlackClient($http, 'xoxb'), 'https://ed.test');
        $sync = new StatusSync($db, $prs, $notifier, 'org-bot[bot]');
        $webhook = new Webhook($sync);

        $prs->reviews = [['id' => 1, 'user' => ['login' => 'leader'], 'state' => 'APPROVED', 'body' => 'LGTM!', 'submitted_at' => '2026-01-02T00:00:00Z', 'html_url' => 'u']];
        $this->assertSame(1, $webhook->handle('pull_request_review', ['repository' => ['owner' => ['login' => 'Org'], 'name' => 'site'], 'pull_request' => ['number' => 9]]));
        $task = $db->one('SELECT * FROM tasks WHERE id = ?', [$taskId]);
        $this->assertSame('approved', $task['review_state']);
        $this->assertSame('success', $task['checks_state']);
        $posts = array_values(array_filter($http->requests, fn ($r) => str_ends_with($r['url'], 'chat.postMessage')));
        $this->assertCount(1, $posts);
        $this->assertStringContainsString('承認されました', $posts[0]['body']['text']);
        $this->assertStringContainsString('LGTM!', json_encode($posts[0]['body']['blocks'], JSON_UNESCAPED_UNICODE));

        // Redelivery: no duplicate DM, timeline not duplicated, bot comment ignored.
        $webhook->handle('pull_request_review', ['repository' => ['owner' => ['login' => 'org'], 'name' => 'site'], 'pull_request' => ['number' => 9]]);
        $posts = array_filter($http->requests, fn ($r) => str_ends_with($r['url'], 'chat.postMessage'));
        $this->assertCount(1, $posts);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM pr_events WHERE task_id = ?', [$taskId]));

        // Opted-out users get nothing.
        $db->update('users', ['notify_prefs' => json_encode(['changes_requested' => false])], 'id = ?', [$uid]);
        $prs->reviews[] = ['id' => 2, 'user' => ['login' => 'leader'], 'state' => 'CHANGES_REQUESTED', 'body' => 'fix', 'submitted_at' => '2026-01-03T00:00:00Z'];
        $sync->sync($db->one('SELECT * FROM tasks WHERE id = ?', [$taskId]));
        $this->assertCount(1, array_filter($http->requests, fn ($r) => str_ends_with($r['url'], 'chat.postMessage')));
        $this->assertSame('changes_requested', $db->value('SELECT review_state FROM tasks WHERE id = ?', [$taskId]));
    }

    public function testSlackManifestYaml(): void
    {
        $yaml = ManifestBuilder::toYaml(ManifestBuilder::build('https://ed.test', 'Team Dev', 3));
        $this->assertStringContainsString('- "chat:write"', $yaml);
        $this->assertStringContainsString('- "https://ed.test/auth/3/callback"', $yaml);
        $this->assertStringContainsString('socket_mode_enabled: false', $yaml);
    }
}
