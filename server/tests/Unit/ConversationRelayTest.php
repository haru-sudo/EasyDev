<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\Claude\Conversation;
use EasyDev\Claude\ModelGateway;
use EasyDev\Claude\ModelOptions;
use EasyDev\Claude\Relay;
use EasyDev\Claude\Usage;
use EasyDev\Tests\Support\TestDb;
use PHPUnit\Framework\TestCase;

final class ConversationRelayTest extends TestCase
{
    public function testToolResultsMustMatchPendingCalls(): void
    {
        $db = TestDb::create();
        $c = new Conversation($db, 1);
        $c->append('user', [['type' => 'text', 'text' => 'hi']]);
        $c->append('assistant', [['type' => 'tool_use', 'id' => 't1', 'name' => 'list_files', 'input' => []], ['type' => 'tool_use', 'id' => 't2', 'name' => 'read_file', 'input' => ['path' => 'a']]]);
        $this->assertSame(['t1', 't2'], $c->pendingToolUseIds());
        try {
            $c->toolResultBlocks([['tool_use_id' => 't1', 'content' => 'x']]);
            $this->fail('accepted partial results');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $blocks = $c->toolResultBlocks([['tool_use_id' => 't2', 'content' => 'b', 'is_error' => true], ['tool_use_id' => 't1', 'content' => '']]);
        $this->assertSame('t1', $blocks[0]['tool_use_id']);
        $this->assertSame('(no output)', $blocks[0]['content']);
        $this->assertTrue($blocks[1]['is_error']);
        // Empty tool input must go back to the API as an object.
        $api = $c->forApi();
        $this->assertInstanceOf(\stdClass::class, $api[1]['content'][0]['input']);
    }

    public function testAdminTeamMessagesAreMarkedForTheAi(): void
    {
        $db = TestDb::create();
        $c = new Conversation($db, 1);
        $c->append('user', [['type' => 'text', 'text' => 'make the title blue']], 10);
        $c->append('assistant', [['type' => 'text', 'text' => 'Done.']]);
        $c->append('user', [['type' => 'text', 'text' => 'use dark blue instead']], 20);
        $this->assertSame([20], $c->otherSpeakers(10));
        $api = $c->forApi([20 => '[admin note]']);
        $this->assertCount(1, $api[0]['content'], 'the requester\'s message is unchanged');
        $this->assertSame('[admin note]', $api[2]['content'][0]['text']);
        $this->assertSame('use dark blue instead', $api[2]['content'][1]['text']);
        $this->assertSame(20, $c->all()[2]['user_id']);
    }

    public function testRelayStreamsSavesAndRecordsUsage(): void
    {
        $db = TestDb::create();
        $settings = TestDb::settings($db);
        $uid = TestDb::user($db);
        $usage = new Usage($db, $settings);
        $gateway = new class implements ModelGateway {
            public array $params = [];
            public function stream(array $params, callable $onEvent): array
            {
                $this->params = $params;
                $onEvent(['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']]);
                $onEvent(['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'こんにちは']]);
                $onEvent(['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => 'tu1', 'name' => 'list_files', 'input' => []]]);
                return ['model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use', 'content' => [['type' => 'text', 'text' => 'こんにちは'], ['type' => 'tool_use', 'id' => 'tu1', 'name' => 'list_files', 'input' => []]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 20, 'cache_read_input_tokens' => 1000]];
            }
            public function create(array $params): array
            {
                return [];
            }
        };
        $conv = new Conversation($db, 5);
        $conv->append('user', [['type' => 'text', 'text' => 'ボタンを青くして']]);
        $events = [];
        $relay = new Relay($gateway, $settings, $usage);
        $relay->run(['id' => 5], ['owner' => 'o', 'name' => 'r', 'base_branch' => 'main', 'guidance' => 'Use 2 spaces'], ['id' => $uid, 'locale' => 'ja', 'daily_token_limit' => null], $conv, ['.env'], true, function (string $e, array $d) use (&$events) {
            $events[] = [$e, $d];
        });

        $this->assertSame('claude-opus-5-5', $gateway->params['model']);
        $this->assertSame(['type' => 'adaptive'], $gateway->params['thinking']);
        $this->assertSame('medium', $gateway->params['outputConfig']['effort']);
        $this->assertSame('default', $gateway->params['fallbacks']);
        $this->assertStringContainsString('Japanese', $gateway->params['system'][0]['text']);
        $this->assertStringContainsString('Use 2 spaces', $gateway->params['system'][0]['text']);
        $this->assertContains('run_command', array_column($gateway->params['tools'], 'name'));
        $this->assertSame(['delta', ['t' => 'text_start', 'i' => 0]], $events[0]);
        $this->assertSame('tool_start', $events[2][1]['t']);
        [$last, $done] = end($events);
        $this->assertSame('done', $last);
        $this->assertSame('tool_use', $done['stopReason']);
        $this->assertSame(['tu1'], $conv->pendingToolUseIds());
        $this->assertSame(100 + 20 + 100, $usage->usedToday($uid));
    }

    public function testLegacyModelOmitsThinking(): void
    {
        $db = TestDb::create();
        $s = TestDb::settings($db);
        $s->set('claude_model', 'claude-haiku-4-5');
        $p = ModelOptions::forSettings($s);
        $this->assertArrayNotHasKey('thinking', $p);
        $this->assertArrayNotHasKey('fallbacks', $p);
    }

    public function testUsageLimit(): void
    {
        $db = TestDb::create();
        $s = TestDb::settings($db);
        $s->set('default_daily_token_limit', '1000');
        $usage = new Usage($db, $s);
        $uid = TestDb::user($db);
        $user = $db->one('SELECT * FROM users WHERE id = ?', [$uid]);
        $this->assertTrue($usage->allowed($user));
        $usage->record($uid, null, 'm', 900, 200, 0, 0);
        $this->assertFalse($usage->allowed($user));
        $db->update('users', ['daily_token_limit' => 0], 'id = ?', [$uid]);
        $this->assertTrue($usage->allowed($db->one('SELECT * FROM users WHERE id = ?', [$uid])));
    }
}
