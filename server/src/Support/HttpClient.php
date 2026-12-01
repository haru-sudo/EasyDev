<?php

declare(strict_types=1);

namespace EasyDev\Support;

/** Minimal JSON/form HTTP client on top of curl, for GitHub, Slack and OAuth providers. */
class HttpClient
{
    public const USER_AGENT = 'EasyDev (+https://github.com/haru-sudo/EasyDev)';

    /**
     * @param array<string,string> $headers
     * @param array<string,mixed>|string|null $body array => JSON unless $form
     * @return array{status:int, headers:array<string,string>, body:string, json:mixed}
     */
    public function request(string $method, string $url, array $headers = [], array|string|null $body = null, bool $form = false, int $timeout = 30): array
    {
        $ch = curl_init($url);
        $hdrs = ['User-Agent: ' . self::USER_AGENT];
        $hasAccept = false;
        foreach ($headers as $k => $v) {
            $hdrs[] = "$k: $v";
            if (strcasecmp($k, 'Accept') === 0) {
                $hasAccept = true;
            }
        }
        if (!$hasAccept) {
            $hdrs[] = 'Accept: application/json';
        }
        if ($body !== null) {
            if (is_array($body)) {
                if ($form) {
                    $body = http_build_query($body);
                    $hdrs[] = 'Content-Type: application/x-www-form-urlencoded';
                } else {
                    $body = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    $hdrs[] = 'Content-Type: application/json; charset=utf-8';
                }
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException("HTTP request failed: $err");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $json = null;
        if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
            $json = json_decode($raw, true);
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => (string) $raw, 'json' => $json];
    }

    /**
     * Streams a (possibly redirected) download straight to a callback, for large archives.
     * @param array<string,string> $headers
     * @param callable(string):void $onChunk
     */
    public function download(string $url, array $headers, callable $onChunk, int $maxBytes): int
    {
        $ch = curl_init($url);
        $hdrs = ['User-Agent: ' . self::USER_AGENT];
        foreach ($headers as $k => $v) {
            $hdrs[] = "$k: $v";
        }
        $total = 0;
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $data) use (&$total, $onChunk, $maxBytes): int {
                $total += strlen($data);
                if ($total > $maxBytes) {
                    return 0; // abort
                }
                $onChunk($data);
                return strlen($data);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($ok === false) {
            throw new \RuntimeException($total > $maxBytes ? 'Repository archive is too large' : "Download failed: $err");
        }
        return $status;
    }
}
