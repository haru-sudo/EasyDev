<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

class PullRequests
{
    public function __construct(private AppClient $gh) {}

    private static function repoPath(string $owner, string $repo): string
    {
        return sprintf('/repos/%s/%s', rawurlencode($owner), rawurlencode($repo));
    }

    /** @return array<string,mixed> */
    public function create(int $inst, string $owner, string $repo, string $head, string $base, string $title, string $body): array
    {
        return $this->gh->api($inst, 'POST', self::repoPath($owner, $repo) . '/pulls', [
            'title' => $title,
            'head' => $head,
            'base' => $base,
            'body' => $body,
            'maintainer_can_modify' => true,
        ])['json'];
    }

    /** @return array<string,mixed> */
    public function get(int $inst, string $owner, string $repo, int $number): array
    {
        return $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/pulls/$number")['json'];
    }

    /** @return list<array<string,mixed>> */
    public function reviews(int $inst, string $owner, string $repo, int $number): array
    {
        return $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/pulls/$number/reviews?per_page=100")['json'] ?? [];
    }

    /** @return list<array<string,mixed>> */
    public function reviewComments(int $inst, string $owner, string $repo, int $number): array
    {
        return $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/pulls/$number/comments?per_page=100")['json'] ?? [];
    }

    /** @return list<array<string,mixed>> */
    public function issueComments(int $inst, string $owner, string $repo, int $number): array
    {
        return $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/issues/$number/comments?per_page=100")['json'] ?? [];
    }

    /** @return list<array<string,mixed>> */
    public function checkRuns(int $inst, string $owner, string $repo, string $sha): array
    {
        $r = $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/commits/$sha/check-runs?per_page=100", null, [403, 404]);
        return $r['status'] === 200 ? ($r['json']['check_runs'] ?? []) : [];
    }

    /** @return array<string,mixed>|null */
    public function combinedStatus(int $inst, string $owner, string $repo, string $sha): ?array
    {
        $r = $this->gh->api($inst, 'GET', self::repoPath($owner, $repo) . "/commits/$sha/status", null, [403, 404]);
        return $r['status'] === 200 ? $r['json'] : null;
    }

    public function update(int $inst, string $owner, string $repo, int $number, array $fields): void
    {
        $this->gh->api($inst, 'PATCH', self::repoPath($owner, $repo) . "/pulls/$number", $fields);
    }
}
