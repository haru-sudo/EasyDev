<?php

declare(strict_types=1);

namespace EasyDev\Tests\Support;

use EasyDev\Support\HttpClient;

/** Records requests and answers them from a list of [method, url-prefix, status, json] routes. */
final class FakeHttp extends HttpClient
{
    /** @var list<array{string,string,int,mixed}> */
    public array $routes = [];
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:mixed}> */
    public array $requests = [];

    public function on(string $method, string $urlPrefix, int $status, mixed $json): self
    {
        $this->routes[] = [$method, $urlPrefix, $status, $json];
        return $this;
    }

    public function request(string $method, string $url, array $headers = [], array|string|null $body = null, bool $form = false, int $timeout = 30): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        foreach ($this->routes as [$m, $prefix, $status, $json]) {
            if ($m === $method && str_starts_with($url, $prefix)) {
                return ['status' => $status, 'headers' => [], 'body' => (string) json_encode($json), 'json' => $json];
            }
        }
        return ['status' => 404, 'headers' => [], 'body' => '{}', 'json' => ['message' => 'no fake route for ' . $url]];
    }
}
