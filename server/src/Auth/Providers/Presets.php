<?php

declare(strict_types=1);

namespace EasyDev\Auth\Providers;

/**
 * Built-in login provider definitions. Admins enable any of these from the admin screen
 * and only fill in the client id / secret (plus optional restrictions).
 */
final class Presets
{
    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        return [
            'slack' => [
                'label' => 'Slack',
                'kind' => 'oidc',
                'issuer' => 'https://slack.com',
                'authorize_url' => 'https://slack.com/openid/connect/authorize',
                'token_url' => 'https://slack.com/api/openid.connect.token',
                'userinfo_url' => 'https://slack.com/api/openid.connect.userInfo',
                'scopes' => 'openid profile email',
                'restrictions' => ['team_id'],
                'docs' => 'https://api.slack.com/authentication/sign-in-with-slack',
            ],
            'google' => [
                'label' => 'Google',
                'kind' => 'oidc',
                'discovery_url' => 'https://accounts.google.com/.well-known/openid-configuration',
                'scopes' => 'openid profile email',
                'restrictions' => ['hosted_domain'],
                'docs' => 'https://developers.google.com/identity/openid-connect/openid-connect',
            ],
            'microsoft' => [
                'label' => 'Microsoft',
                'kind' => 'oidc',
                'discovery_url' => 'https://login.microsoftonline.com/{tenant}/v2.0/.well-known/openid-configuration',
                'scopes' => 'openid profile email',
                'restrictions' => ['tenant'],
                'docs' => 'https://learn.microsoft.com/entra/identity-platform/v2-protocols-oidc',
            ],
            'discord' => [
                'label' => 'Discord',
                'kind' => 'oauth2',
                'authorize_url' => 'https://discord.com/oauth2/authorize',
                'token_url' => 'https://discord.com/api/oauth2/token',
                'userinfo_url' => 'https://discord.com/api/users/@me',
                'scopes' => 'identify email',
                'restrictions' => ['guild_id'],
                'docs' => 'https://discord.com/developers/docs/topics/oauth2',
            ],
            'github' => [
                'label' => 'GitHub',
                'kind' => 'oauth2',
                'authorize_url' => 'https://github.com/login/oauth/authorize',
                'token_url' => 'https://github.com/login/oauth/access_token',
                'userinfo_url' => 'https://api.github.com/user',
                'scopes' => 'read:user user:email',
                'restrictions' => ['org'],
                'docs' => 'https://docs.github.com/apps/oauth-apps/building-oauth-apps/authorizing-oauth-apps',
            ],
            'line' => [
                'label' => 'LINE',
                'kind' => 'oidc',
                'issuer' => 'https://access.line.me',
                'authorize_url' => 'https://access.line.me/oauth2/v2.1/authorize',
                'token_url' => 'https://api.line.me/oauth2/v2.1/token',
                'userinfo_url' => 'https://api.line.me/oauth2/v2.1/userinfo',
                'scopes' => 'openid profile email',
                'restrictions' => [],
                'docs' => 'https://developers.line.biz/en/docs/line-login/integrate-line-login/',
            ],
            'oidc' => [
                'label' => 'OpenID Connect',
                'kind' => 'oidc',
                'discovery_url' => '',
                'scopes' => 'openid profile email',
                'restrictions' => [],
                'docs' => 'https://openid.net/specs/openid-connect-discovery-1_0.html',
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }
}
