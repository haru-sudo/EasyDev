<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

use EasyDev\Support\Config;
use EasyDev\Support\HttpClient;
use EasyDev\Support\Settings;

/** GitHub App authentication (RS256 app JWT -> installation tokens) and REST calls. */
class AppClient
{
    public const API = 'https://api.github.com';

    /** @var array<int, array{token:string, expires:int}> */
    private array $tokens = [];

    public function __construct(protected Settings $settings, protected HttpClient $http) {}

    public function isConfigured(): bool
    {
        return $this->settings->get('github_app_id') !== null && $this->settings->has('github_private_key');
    }

    public function appJwt(): string
    {
        $appId = (string) $this->settings->get('github_app_id');
        $key = (string) $this->settings->get('github_private_key');
        $now = time();
        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = $b64((string) json_encode(['iat' => $now - 60, 'exp' => $now + 540, 'iss' => $appId]));
        $signature = '';
        $pkey = openssl_pkey_get_private($key);
        if ($pkey === false || !openssl_sign("$header.$payload", $signature, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Invalid GitHub App private key');
        }
        return "$header.$payload." . $b64($signature);
    }

    public function installationToken(int $installationId): string
    {
        $cached = $this->tokens[$installationId] ?? $this->readTokenCache($installationId);
        if ($cached !== null && $cached['expires'] > time() + 120) {
            return $cached['token'];
        }
        $r = $this->http->request('POST', self::API . "/app/installations/$installationId/access_tokens", $this->appHeaders());
        if ($r['status'] !== 201 || empty($r['json']['token'])) {
            throw new GitHubException('Could not get an installation token: ' . ($r['json']['message'] ?? $r['status']), $r['status']);
        }
        $entry = ['token' => (string) $r['json']['token'], 'expires' => (int) strtotime((string) $r['json']['expires_at'])];
        $this->tokens[$installationId] = $entry;
        $this->writeTokenCache($installationId, $entry);
        return $entry['token'];
    }

    /** @return array<string,string> */
    public function appHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->appJwt(),
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];
    }

    /** @return array<string,string> */
    public function installationHeaders(int $installationId): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->installationToken($installationId),
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];
    }

    /**
     * Installation-authenticated API call. Throws on 4xx/5xx unless the status is in $allow.
     * @param array<string,mixed>|null $body
     * @param list<int> $allow
     * @return array{status:int, json:mixed, headers:array<string,string>, body:string}
     */
    public function api(int $installationId, string $method, string $path, ?array $body = null, array $allow = []): array
    {
        $r = $this->http->request($method, self::API . $path, $this->installationHeaders($installationId), $body);
        if ($r['status'] >= 400 && !in_array($r['status'], $allow, true)) {
            $msg = is_array($r['json']) ? (string) ($r['json']['message'] ?? '') : '';
            throw new GitHubException("GitHub API $method $path failed ($r[status]) $msg", $r['status']);
        }
        return $r;
    }

    /** @return array{status:int, json:mixed, headers:array<string,string>, body:string} */
    public function appApi(string $method, string $path): array
    {
        $r = $this->http->request($method, self::API . $path, $this->appHeaders());
        if ($r['status'] >= 400) {
            throw new GitHubException("GitHub API $method $path failed ($r[status])", $r['status']);
        }
        return $r;
    }

    /** @return list<array<string,mixed>> */
    public function installations(): array
    {
        $out = [];
        for ($page = 1; $page <= 10; $page++) {
            $r = $this->appApi('GET', "/app/installations?per_page=100&page=$page");
            $items = is_array($r['json']) ? $r['json'] : [];
            $out = [...$out, ...$items];
            if (count($items) < 100) {
                break;
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function installationRepositories(int $installationId): array
    {
        $out = [];
        for ($page = 1; $page <= 20; $page++) {
            $r = $this->api($installationId, 'GET', "/installation/repositories?per_page=100&page=$page");
            $items = $r['json']['repositories'] ?? [];
            $out = [...$out, ...$items];
            if (count($items) < 100) {
                break;
            }
        }
        return $out;
    }

    /** @return array{token:string, expires:int}|null */
    private function readTokenCache(int $id): ?array
    {
        $f = Config::storageDir() . "/cache/gh-token-$id.php";
        if (!is_file($f)) {
            return null;
        }
        $v = @include $f;
        return is_array($v) && isset($v['token'], $v['expires']) ? $v : null;
    }

    /** @param array{token:string, expires:int} $entry */
    private function writeTokenCache(int $id, array $entry): void
    {
        $dir = Config::storageDir() . '/cache';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            return;
        }
        @file_put_contents("$dir/gh-token-$id.php", '<?php return ' . var_export($entry, true) . ';', LOCK_EX);
        @chmod("$dir/gh-token-$id.php", 0600);
    }
}
