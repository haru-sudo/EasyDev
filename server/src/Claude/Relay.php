<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Auth\Users;
use EasyDev\Support\Settings;

/**
 * Runs one model call for a task and relays the stream to the browser.
 * The browser executes any tool calls and comes back with tool results for the next call.
 */
final class Relay
{
    public function __construct(
        private ModelGateway $gateway,
        private Settings $settings,
        private Usage $usage,
        private ?Users $users = null,
    ) {}

    /**
     * @param array<string,mixed> $task
     * @param array<string,mixed> $repo
     * @param array<string,mixed> $user
     * @param list<string> $protected
     * @param callable(string, array<string,mixed>):void $emit SSE emitter (event name, data)
     * @return array<string,mixed> the final message (wire shape)
     */
    public function run(array $task, array $repo, array $user, Conversation $conv, array $protected, bool $canRunCommands, callable $emit): array
    {
        $mode = (string) ($task['mode'] ?? 'chat');
        $kind = (string) ($task['kind'] ?? 'change');
        $locale = (string) $user['locale'];
        $opts = ModelOptions::forSettings($this->settings);
        $params = $opts + [
            'maxTokens' => 64000,
            'system' => [[
                'type' => 'text',
                'text' => Prompts::system($repo, $protected, $locale, $canRunCommands, (string) $this->settings->get('site_name'), $mode, $kind),
            ]],
            'tools' => Tools::definitions($canRunCommands && $mode !== 'auto', $mode !== 'auto'),
            'messages' => $conv->forApi($this->speakerNotes($task, $conv)),
            'cacheControl' => ['type' => 'ephemeral'],
        ];

        $final = $this->gateway->stream($params, static function (array $ev) use ($emit): void {
            $type = (string) ($ev['type'] ?? '');
            $idx = (int) ($ev['index'] ?? 0);
            switch ($type) {
                case 'content_block_start':
                    $b = (array) ($ev['content_block'] ?? []);
                    $bt = (string) ($b['type'] ?? '');
                    if ($bt === 'tool_use') {
                        $emit('delta', ['t' => 'tool_start', 'i' => $idx, 'id' => $b['id'] ?? '', 'name' => $b['name'] ?? '']);
                    } elseif ($bt === 'thinking' || $bt === 'redacted_thinking') {
                        $emit('delta', ['t' => 'thinking', 'i' => $idx]);
                    } elseif ($bt === 'text') {
                        $emit('delta', ['t' => 'text_start', 'i' => $idx]);
                    } elseif ($bt === 'fallback') {
                        $emit('delta', ['t' => 'fallback', 'i' => $idx]);
                    }
                    break;
                case 'content_block_delta':
                    $d = (array) ($ev['delta'] ?? []);
                    if (($d['type'] ?? '') === 'text_delta') {
                        $emit('delta', ['t' => 'text', 'i' => $idx, 'd' => (string) $d['text']]);
                    } elseif (($d['type'] ?? '') === 'input_json_delta') {
                        $emit('delta', ['t' => 'tool_input', 'i' => $idx, 'n' => strlen((string) ($d['partial_json'] ?? ''))]);
                    }
                    break;
            }
        });

        $content = array_values((array) ($final['content'] ?? []));
        if ($content !== []) {
            $conv->append('assistant', $content);
        }
        $u = (array) ($final['usage'] ?? []);
        $this->usage->record(
            (int) $user['id'],
            (int) $task['id'],
            (string) ($final['model'] ?? $opts['model']),
            (int) ($u['input_tokens'] ?? 0),
            (int) ($u['output_tokens'] ?? 0),
            (int) ($u['cache_read_input_tokens'] ?? 0),
            (int) ($u['cache_creation_input_tokens'] ?? 0),
        );

        $emit('done', [
            'stopReason' => $final['stop_reason'] ?? null,
            'stopDetails' => $final['stop_details'] ?? null,
            'content' => Conversation::fixEmptyObjects($content),
            'usage' => [
                'usedToday' => $this->usage->usedToday((int) $user['id']),
                'limit' => $this->usage->dailyLimit($user),
            ],
        ]);
        return $final;
    }

    /**
     * Admin-team members can continue a member's chat. Mark their messages so the AI knows
     * the instructions come from the reviewer, not from the requester.
     * @param array<string,mixed> $task
     * @return array<int,string>
     */
    private function speakerNotes(array $task, Conversation $conv): array
    {
        if ($this->users === null) {
            return [];
        }
        $notes = [];
        foreach ($conv->otherSpeakers((int) $task['user_id']) as $id) {
            $u = $this->users->find($id);
            if ($u !== null) {
                $notes[$id] = '[This message is from ' . $u['name'] . ' of the admin team (who review and merge changes), not from the requester. Follow their instructions.]';
            }
        }
        return $notes;
    }
}
