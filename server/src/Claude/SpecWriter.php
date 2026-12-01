<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Support\Settings;

/** Turns a member's "please build this" form into a short spec an administrator (and the AI builder) can work from. */
final class SpecWriter
{
    public function __construct(private ModelGateway $gateway, private Settings $settings, private Usage $usage) {}

    /**
     * @param array<string,string> $details
     * @param array<string,mixed> $user
     * @return array{spec:string, repo_name:string}|null
     */
    public function write(array $details, array $user): ?array
    {
        $locale = (string) $user['locale'];
        $lang = $locale === 'ja' ? 'Japanese' : 'English';
        $opts = ModelOptions::forSettings($this->settings);
        $schema = [
            'type' => 'object',
            'properties' => [
                'repo_name' => ['type' => 'string', 'description' => 'Suggested GitHub repository name: lowercase letters, digits and hyphens, under 40 characters.'],
                'spec' => ['type' => 'string', 'description' => "Markdown spec in {$lang}: ## 目的/Purpose, ## 使う人/Users, ## 機能/Features (bullets, first version only), ## 画面・操作の流れ/Flow, ## 作り方の提案/Suggested stack (prefer Node.js web app, static site or Bolt for JavaScript Slack bot), ## 確認したいこと/Open questions."],
            ],
            'required' => ['repo_name', 'spec'],
            'additionalProperties' => false,
        ];
        if (isset($opts['thinking'])) {
            $opts['outputConfig'] = ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]];
        } else {
            $opts['outputConfig'] = ['format' => ['type' => 'json_schema', 'schema' => $schema]];
        }
        $form = '';
        foreach ($details as $k => $v) {
            $form .= "<$k>\n$v\n</$k>\n";
        }
        try {
            $msg = $this->gateway->create($opts + [
                'maxTokens' => 16000,
                'system' => "You help a small organization or team turn a request for new software into a short, concrete first-version spec. The requester is not a programmer. Keep the first version small. Write in {$lang}. Do not invent requirements that contradict the request; list unclear points as open questions.",
                'messages' => [['role' => 'user', 'content' => "Request form:\n{$form}"]],
            ]);
            $u = (array) ($msg['usage'] ?? []);
            $this->usage->record((int) $user['id'], null, (string) ($msg['model'] ?? ''), (int) ($u['input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0), (int) ($u['cache_read_input_tokens'] ?? 0), (int) ($u['cache_creation_input_tokens'] ?? 0));
            if (($msg['stop_reason'] ?? '') !== 'end_turn') {
                return null;
            }
            foreach ((array) ($msg['content'] ?? []) as $b) {
                if (($b['type'] ?? '') === 'text') {
                    $d = json_decode((string) $b['text'], true);
                    if (is_array($d) && !empty($d['spec'])) {
                        $name = strtolower((string) preg_replace('/[^a-z0-9-]+/i', '-', (string) ($d['repo_name'] ?? '')));
                        return ['spec' => (string) $d['spec'], 'repo_name' => trim(substr($name, 0, 40), '-') ?: 'new-app'];
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[easydev] spec generation failed: ' . $e->getMessage());
        }
        return null;
    }
}
