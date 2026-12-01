<?php

declare(strict_types=1);

namespace EasyDev\Tests\Support;

use EasyDev\GitHub\AppClient;
use EasyDev\GitHub\PullRequests;
use EasyDev\GitHub\RepoService;
use EasyDev\Support\Config;

/**
 * File-backed fake of the GitHub pieces EasyDev uses, for end-to-end tests.
 * The repository content comes from a local directory (e.g. examples/web-app).
 */
final class FakeGitHubState
{
    public static function path(): string
    {
        return Config::storageDir() . '/fake-github.json';
    }

    /** @return array<string,mixed> */
    public static function load(): array
    {
        $s = is_file(self::path()) ? json_decode((string) file_get_contents(self::path()), true) : null;
        return is_array($s) ? $s : ['prs' => [], 'reviews' => [], 'commits' => [], 'branches' => []];
    }

    /** @param array<string,mixed> $s */
    public static function save(array $s): void
    {
        file_put_contents(self::path(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

final class FakeAppClient extends AppClient
{
    public function __construct() {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function installations(): array
    {
        return [['id' => 1, 'account' => ['login' => 'org']]];
    }

    public function installationRepositories(int $installationId): array
    {
        return [['owner' => ['login' => 'org'], 'name' => 'site', 'full_name' => 'org/site', 'private' => true, 'default_branch' => 'main', 'description' => 'Team website']];
    }
}

final class FakeRepoService extends RepoService
{
    public function __construct(private string $sourceDir) {}

    public function branchHead(int $inst, string $owner, string $repo, string $branch): ?string
    {
        if ($branch === 'main') {
            return 'base000';
        }
        return FakeGitHubState::load()['branches'][$branch] ?? null;
    }

    public function repository(int $inst, string $owner, string $repo): array
    {
        return ['owner' => ['login' => $owner], 'name' => $repo, 'default_branch' => 'main', 'description' => 'Team website'];
    }

    public function streamTarball(int $inst, string $owner, string $repo, string $sha, callable $onChunk): void
    {
        $tmp = sys_get_temp_dir() . '/easydev-e2e-' . getmypid() . '-' . bin2hex(random_bytes(3));
        $tar = new \PharData($tmp . '.tar');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->sourceDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $rel = substr($file->getPathname(), strlen($this->sourceDir) + 1);
            if (str_starts_with($rel, 'node_modules/')) {
                continue;
            }
            $tar->addFile($file->getPathname(), "team-site-$sha/$rel");
        }
        $tar->compress(\Phar::GZ);
        $onChunk((string) file_get_contents($tmp . '.tar.gz'));
        @unlink($tmp . '.tar');
        @unlink($tmp . '.tar.gz');
    }

    public function commit(int $inst, string $owner, string $repo, string $branch, string $parentSha, array $files, string $message, bool $branchExists): string
    {
        $s = FakeGitHubState::load();
        $sha = substr(sha1($message . microtime()), 0, 12);
        $s['commits'][] = ['sha' => $sha, 'branch' => $branch, 'parent' => $parentSha, 'message' => $message, 'files' => array_map(static fn ($c) => $c === null ? null : $c, $files)];
        $s['branches'][$branch] = $sha;
        foreach ($s['prs'] as &$pr) {
            if ($pr['head']['ref'] === $branch) {
                $pr['head']['sha'] = $sha;
            }
        }
        FakeGitHubState::save($s);
        return $sha;
    }
}

final class FakePullRequests extends PullRequests
{
    public function __construct() {}

    public function create(int $inst, string $owner, string $repo, string $head, string $base, string $title, string $body): array
    {
        $s = FakeGitHubState::load();
        $n = count($s['prs']) + 1;
        $s['prs'][(string) $n] = ['number' => $n, 'title' => $title, 'body' => $body, 'state' => 'open', 'merged' => false, 'head' => ['ref' => $head, 'sha' => $s['branches'][$head] ?? ''], 'html_url' => "https://github.com/$owner/$repo/pull/$n"];
        FakeGitHubState::save($s);
        return $s['prs'][(string) $n];
    }

    public function get(int $inst, string $owner, string $repo, int $number): array
    {
        return FakeGitHubState::load()['prs'][(string) $number];
    }

    public function reviews(int $inst, string $owner, string $repo, int $number): array
    {
        return array_values(array_filter(FakeGitHubState::load()['reviews'], static fn ($r) => (int) $r['pr'] === $number));
    }

    public function reviewComments(int $inst, string $owner, string $repo, int $number): array
    {
        return [];
    }

    public function issueComments(int $inst, string $owner, string $repo, int $number): array
    {
        return [];
    }

    public function checkRuns(int $inst, string $owner, string $repo, string $sha): array
    {
        return [['status' => 'completed', 'conclusion' => 'success']];
    }

    public function combinedStatus(int $inst, string $owner, string $repo, string $sha): ?array
    {
        return null;
    }
}
