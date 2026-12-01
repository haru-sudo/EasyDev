<?php

declare(strict_types=1);

namespace EasyDev\Slack;

use EasyDev\Support\HttpClient;

class SlackClient
{
    public function __construct(private HttpClient $http, private string $botToken) {}

    /** @param array<string,mixed> $args @return array<string,mixed> */
    public function call(string $method, array $args = [], bool $form = false): array
    {
        $r = $this->http->request('POST', 'https://slack.com/api/' . $method, ['Authorization' => 'Bearer ' . $this->botToken], $args, form: $form);
        $json = is_array($r['json']) ? $r['json'] : ['ok' => false, 'error' => 'http_' . $r['status']];
        return $json;
    }

    public function lookupUserIdByEmail(string $email): ?string
    {
        $r = $this->call('users.lookupByEmail', ['email' => $email], form: true);
        return !empty($r['ok']) ? (string) $r['user']['id'] : null;
    }

    /** @param list<array<string,mixed>> $blocks @return array<string,mixed> */
    public function dm(string $slackUserId, string $text, array $blocks = []): array
    {
        $open = $this->call('conversations.open', ['users' => $slackUserId]);
        $channel = !empty($open['ok']) ? (string) $open['channel']['id'] : $slackUserId;
        $args = ['channel' => $channel, 'text' => $text, 'unfurl_links' => false];
        if ($blocks !== []) {
            $args['blocks'] = $blocks;
        }
        return $this->call('chat.postMessage', $args);
    }

    /** @return array<string,mixed> */
    public function authTest(): array
    {
        return $this->call('auth.test');
    }
}
