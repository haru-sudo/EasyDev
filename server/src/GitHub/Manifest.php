<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

/** GitHub App manifest used by the one-click "create GitHub App" flow. */
final class Manifest
{
    /** @return array<string,mixed> */
    public static function build(string $baseUrl, string $siteName): array
    {
        $suffix = substr(bin2hex(random_bytes(3)), 0, 5);
        return [
            'name' => mb_substr($siteName . ' bot ' . $suffix, 0, 34),
            'url' => $baseUrl . '/',
            'hook_attributes' => ['url' => $baseUrl . '/api/github/webhook', 'active' => true],
            'redirect_url' => $baseUrl . '/github/manifest/callback',
            'setup_url' => $baseUrl . '/admin/repositories',
            'setup_on_update' => true,
            'public' => false,
            'default_permissions' => [
                'contents' => 'write',
                'pull_requests' => 'write',
                'issues' => 'read',
                'checks' => 'read',
                'statuses' => 'read',
                'metadata' => 'read',
            ],
            'default_events' => [
                'pull_request',
                'pull_request_review',
                'pull_request_review_comment',
                'issue_comment',
                'check_suite',
                'check_run',
                'status',
            ],
        ];
    }

    /** Where the browser posts the manifest form. */
    public static function targetUrl(?string $org): string
    {
        return $org !== null && $org !== ''
            ? 'https://github.com/organizations/' . rawurlencode($org) . '/settings/apps/new'
            : 'https://github.com/settings/apps/new';
    }
}
