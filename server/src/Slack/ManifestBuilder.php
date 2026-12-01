<?php

declare(strict_types=1);

namespace EasyDev\Slack;

/**
 * Generates a Slack App manifest that covers both "Sign in with Slack" and the
 * notification bot, so admins can create the app by pasting it into api.slack.com.
 */
final class ManifestBuilder
{
    /** @return array<string,mixed> */
    public static function build(string $baseUrl, string $siteName, ?int $slackProviderId): array
    {
        $manifest = [
            'display_information' => [
                'name' => mb_substr($siteName, 0, 35),
                'description' => 'Notifies you about your EasyDev change requests.',
                'background_color' => '#2b6cb0',
            ],
            'features' => [
                'app_home' => ['home_tab_enabled' => false, 'messages_tab_enabled' => true, 'messages_tab_read_only_enabled' => true],
                'bot_user' => ['display_name' => mb_substr($siteName, 0, 80), 'always_online' => true],
            ],
            'oauth_config' => [
                'scopes' => [
                    'bot' => ['chat:write', 'im:write', 'users:read', 'users:read.email'],
                    'user' => ['openid', 'email', 'profile'],
                ],
            ],
            'settings' => [
                'org_deploy_enabled' => false,
                'socket_mode_enabled' => false,
                'token_rotation_enabled' => false,
            ],
        ];
        if ($slackProviderId !== null) {
            $manifest['oauth_config']['redirect_urls'] = [$baseUrl . '/auth/' . $slackProviderId . '/callback'];
        } else {
            $manifest['oauth_config']['redirect_urls'] = [$baseUrl . '/auth/slack/callback'];
        }
        return $manifest;
    }

    /** @param array<string,mixed> $data */
    public static function toYaml(array $data, int $indent = 0): string
    {
        $out = '';
        $pad = str_repeat('  ', $indent);
        $isList = array_is_list($data);
        foreach ($data as $k => $v) {
            $prefix = $isList ? $pad . '- ' : $pad . $k . ':';
            if (is_array($v)) {
                if ($v === []) {
                    $out .= $prefix . ($isList ? '[]' : ' []') . "\n";
                } elseif ($isList) {
                    $out .= $pad . "-\n" . self::toYaml($v, $indent + 1);
                } else {
                    $out .= $prefix . "\n" . self::toYaml($v, $indent + 1);
                }
            } else {
                $scalar = match (true) {
                    is_bool($v) => $v ? 'true' : 'false',
                    is_int($v), is_float($v) => (string) $v,
                    default => json_encode((string) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                };
                $out .= $prefix . ($isList ? '' : ' ') . $scalar . "\n";
            }
        }
        return $out;
    }
}
