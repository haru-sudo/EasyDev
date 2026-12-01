<?php

declare(strict_types=1);

namespace EasyDev\Http;

final class Request
{
    /** @var array<string,string> */
    public array $params = [];
    private ?array $jsonCache = null;

    /**
     * @param array<string,mixed> $query
     * @param array<string,string> $headers lower-cased names
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        private readonly string $rawBody,
    ) {}

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = self::basePath();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            '/' . ltrim($path, '/'),
            $_GET,
            $headers,
            (string) file_get_contents('php://input'),
        );
    }

    /** Sub-directory the app is installed under (e.g. "/easydev"), without trailing slash. */
    public static function basePath(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(dirname($script), '/');
        // Served through the repository's root .htaccess: SCRIPT_NAME is /<base>/server/public/index.php.
        // With the document root pointed at server/public it is /index.php.
        if (str_ends_with($dir, '/server/public')) {
            $dir = substr($dir, 0, -14);
        } elseif (str_ends_with($dir, '/public')) {
            $dir = substr($dir, 0, -7);
        }
        return $dir === '.' ? '' : $dir;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function raw(): string
    {
        return $this->rawBody;
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if ($this->jsonCache === null) {
            $data = $this->rawBody === '' ? [] : json_decode($this->rawBody, true);
            $this->jsonCache = is_array($data) ? $data : [];
        }
        return $this->jsonCache;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json()[$key] ?? $default;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public function param(string $key): string
    {
        return $this->params[$key] ?? '';
    }

    public function intParam(string $key): int
    {
        return (int) ($this->params[$key] ?? 0);
    }
}
