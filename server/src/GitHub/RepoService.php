<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

use EasyDev\Support\HttpClient;

/** Repository reads and commits through the GitHub REST API (no git CLI needed on the server). */
class RepoService
{
    public const MAX_ARCHIVE_BYTES = 60_000_000;

    public function __construct(private AppClient $gh, private HttpClient $http) {}

    public function branchHead(int $inst, string $owner, string $repo, string $branch): ?string
    {
        $r = $this->gh->api($inst, 'GET', sprintf('/repos/%s/%s/branches/%s', rawurlencode($owner), rawurlencode($repo), rawurlencode($branch)), null, [404]);
        return $r['status'] === 404 ? null : (string) $r['json']['commit']['sha'];
    }

    /** @return array<string,mixed> */
    public function repository(int $inst, string $owner, string $repo): array
    {
        return $this->gh->api($inst, 'GET', sprintf('/repos/%s/%s', rawurlencode($owner), rawurlencode($repo)))['json'];
    }

    /** Stream the tar.gz of a commit to $onChunk. */
    public function streamTarball(int $inst, string $owner, string $repo, string $sha, callable $onChunk): void
    {
        $url = sprintf('%s/repos/%s/%s/tarball/%s', AppClient::API, rawurlencode($owner), rawurlencode($repo), rawurlencode($sha));
        $status = $this->http->download($url, $this->gh->installationHeaders($inst), $onChunk, self::MAX_ARCHIVE_BYTES);
        if ($status >= 400) {
            throw new GitHubException("Archive download failed ($status)", $status);
        }
    }

    /** Raw file content at a ref, or null if missing. */
    public function fileContent(int $inst, string $owner, string $repo, string $path, string $ref): ?string
    {
        $r = $this->gh->api($inst, 'GET', sprintf('/repos/%s/%s/contents/%s?ref=%s', rawurlencode($owner), rawurlencode($repo), implode('/', array_map('rawurlencode', explode('/', $path))), rawurlencode($ref)), null, [404]);
        if ($r['status'] === 404 || !is_array($r['json']) || !isset($r['json']['content'])) {
            return null;
        }
        return (string) base64_decode((string) $r['json']['content']);
    }

    /**
     * Create a commit on $branch containing $files on top of $parentSha.
     * @param array<string, ?string> $files path => content (null = delete)
     * @return string new commit sha
     */
    public function commit(int $inst, string $owner, string $repo, string $branch, string $parentSha, array $files, string $message, bool $branchExists): string
    {
        $base = sprintf('/repos/%s/%s/git', rawurlencode($owner), rawurlencode($repo));
        $parent = $this->gh->api($inst, 'GET', "$base/commits/$parentSha")['json'];
        $baseTree = (string) $parent['tree']['sha'];
        $modes = $this->treeModes($inst, $base, $baseTree);

        $entries = [];
        foreach ($files as $path => $content) {
            if ($content === null) {
                if (isset($modes[$path])) {
                    $entries[] = ['path' => $path, 'mode' => $modes[$path], 'type' => 'blob', 'sha' => null];
                }
                continue;
            }
            $blob = $this->gh->api($inst, 'POST', "$base/blobs", ['content' => base64_encode($content), 'encoding' => 'base64'])['json'];
            $entries[] = ['path' => $path, 'mode' => $modes[$path] ?? '100644', 'type' => 'blob', 'sha' => (string) $blob['sha']];
        }
        if ($entries === []) {
            throw new \InvalidArgumentException('There are no changes to commit');
        }
        $tree = $this->gh->api($inst, 'POST', "$base/trees", ['base_tree' => $baseTree, 'tree' => $entries])['json'];
        $commit = $this->gh->api($inst, 'POST', "$base/commits", [
            'message' => $message,
            'tree' => (string) $tree['sha'],
            'parents' => [$parentSha],
        ])['json'];
        $sha = (string) $commit['sha'];
        if ($branchExists) {
            $this->gh->api($inst, 'PATCH', "$base/refs/heads/" . implode('/', array_map('rawurlencode', explode('/', $branch))), ['sha' => $sha, 'force' => false]);
        } else {
            $this->gh->api($inst, 'POST', "$base/refs", ['ref' => "refs/heads/$branch", 'sha' => $sha]);
        }
        return $sha;
    }

    /** @return array<string,string> path => mode */
    private function treeModes(int $inst, string $base, string $treeSha): array
    {
        $r = $this->gh->api($inst, 'GET', "$base/trees/$treeSha?recursive=1");
        $out = [];
        foreach ($r['json']['tree'] ?? [] as $e) {
            if (($e['type'] ?? '') === 'blob') {
                $out[(string) $e['path']] = (string) $e['mode'];
            }
        }
        return $out;
    }
}
