<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Support\Settings;

/** Asks Claude for a PR title and description, using structured output. */
final class PrWriter
{
    public function __construct(private ModelGateway $gateway, private Settings $settings, private Usage $usage) {}

    /**
     * @param array<string,mixed> $task
     * @param array<string,mixed> $user
     * @return array{title:string, body:string}
     */
    public function write(array $task, array $user, string $conversationSummary, string $diff): array
    {
        $locale = (string) $user['locale'];
        $opts = ModelOptions::forSettings($this->settings);
        $opts['outputConfig'] = ($opts['outputConfig'] ?? []) + [];
        if (isset($opts['thinking'])) {
            $opts['outputConfig']['effort'] = 'low';
        } else {
            unset($opts['outputConfig']);
        }
        $schema = [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Short PR title, under 70 characters.'],
                'body' => ['type' => 'string', 'description' => 'Markdown description with sections: summary of the request, what changed (bullets), how to check it.'],
            ],
            'required' => ['title', 'body'],
            'additionalProperties' => false,
        ];
        $opts['outputConfig']['format'] = ['type' => 'json_schema', 'schema' => $schema];
        if (mb_strlen($diff) > 60000) {
            $diff = mb_substr($diff, 0, 60000) . "\n...[diff truncated]";
        }
        $prompt = "Original request from the member:\n<request>\n{$task['request']}\n</request>\n\n"
            . "What happened in the conversation (assistant summaries):\n<conversation>\n{$conversationSummary}\n</conversation>\n\n"
            . "Diff of the change:\n<diff>\n{$diff}\n</diff>\n\nWrite the pull request title and description.";
        try {
            $msg = $this->gateway->create($opts + [
                'maxTokens' => 16000,
                'system' => Prompts::prWriterSystem($locale),
                'messages' => [['role' => 'user', 'content' => $prompt]],
            ]);
            $u = (array) ($msg['usage'] ?? []);
            $this->usage->record((int) $user['id'], (int) $task['id'], (string) ($msg['model'] ?? ''), (int) ($u['input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0), (int) ($u['cache_read_input_tokens'] ?? 0), (int) ($u['cache_creation_input_tokens'] ?? 0));
            if (($msg['stop_reason'] ?? '') === 'end_turn') {
                foreach ((array) ($msg['content'] ?? []) as $b) {
                    if (($b['type'] ?? '') === 'text') {
                        $data = json_decode((string) $b['text'], true);
                        if (is_array($data) && !empty($data['title'])) {
                            return ['title' => mb_substr((string) $data['title'], 0, 120), 'body' => (string) ($data['body'] ?? '')];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[easydev] PR description generation failed: ' . $e->getMessage());
        }
        return ['title' => mb_substr((string) $task['title'], 0, 120), 'body' => (string) $task['request']];
    }
}
