<?php

declare(strict_types=1);

namespace EasyDev\Http;

final class Router
{
    /** @var list<array{string,string,callable,array<string,mixed>}> */
    private array $routes = [];

    /** @param callable(Request):Response $handler @param array<string,mixed> $opts */
    public function add(string $method, string $pattern, callable $handler, array $opts = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler, $opts];
    }

    /** @return array{callable, array<string,mixed>}|null */
    public function match(Request $req): ?array
    {
        $methodMismatch = false;
        foreach ($this->routes as [$method, $regex, $handler, $opts]) {
            if (preg_match($regex, $req->path, $m)) {
                if ($method !== $req->method) {
                    $methodMismatch = true;
                    continue;
                }
                $req->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$handler, $opts];
            }
        }
        if ($methodMismatch) {
            throw new HttpException(405, 'method_not_allowed', 'Method not allowed');
        }
        return null;
    }
}
