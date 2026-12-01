<?php

declare(strict_types=1);

namespace EasyDev\GitHub;

/** Validates repository-relative paths that members (via the AI) want to change. */
final class PathPolicy
{
    public const DEFAULT_PROTECTED = [
        '.github/workflows/**',
        '.easydev.yml',
        '**/.env',
        '**/.env.*',
        '.env',
        '.env.*',
    ];

    public const MAX_FILE_BYTES = 1_000_000;
    public const MAX_TOTAL_BYTES = 8_000_000;
    public const MAX_FILES = 300;

    /** @param list<string> $protected */
    public function __construct(private array $protected = self::DEFAULT_PROTECTED) {}

    /** @param string|null $json JSON array stored on the repository row */
    public static function forRepository(?string $json): self
    {
        $list = json_decode((string) $json, true);
        return new self(is_array($list) ? array_values(array_filter(array_map('strval', $list))) : self::DEFAULT_PROTECTED);
    }

    /** Returns the normalised path or throws. */
    public function normalize(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new \InvalidArgumentException("Invalid path: $path");
        }
        $path = preg_replace('#^\./#', '', $path) ?? $path;
        if (str_starts_with($path, '/')) {
            throw new \InvalidArgumentException("Absolute paths are not allowed: $path");
        }
        $parts = explode('/', $path);
        foreach ($parts as $p) {
            if ($p === '' || $p === '.' || $p === '..') {
                throw new \InvalidArgumentException("Invalid path segment in: $path");
            }
            if (strcasecmp($p, '.git') === 0) {
                throw new \InvalidArgumentException("The .git directory cannot be changed: $path");
            }
        }
        if (strlen($path) > 600) {
            throw new \InvalidArgumentException('Path too long');
        }
        return $path;
    }

    public function isProtected(string $path): bool
    {
        foreach ($this->protected as $glob) {
            if (preg_match(self::globToRegex($glob), $path)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> */
    public function protectedPatterns(): array
    {
        return $this->protected;
    }

    /**
     * Validate a full change set.
     * @param array<string, ?string> $files path => new content (binary string) or null for deletion
     * @return array<string, ?string> normalised
     */
    public function validateChangeSet(array $files): array
    {
        if (count($files) > self::MAX_FILES) {
            throw new \InvalidArgumentException('Too many changed files');
        }
        $out = [];
        $total = 0;
        foreach ($files as $path => $content) {
            $norm = $this->normalize((string) $path);
            if ($this->isProtected($norm)) {
                throw new \InvalidArgumentException("This file is protected by the administrator: $norm");
            }
            if ($content !== null) {
                $len = strlen($content);
                if ($len > self::MAX_FILE_BYTES) {
                    throw new \InvalidArgumentException("File too large: $norm");
                }
                $total += $len;
            }
            $out[$norm] = $content;
        }
        if ($total > self::MAX_TOTAL_BYTES) {
            throw new \InvalidArgumentException('Change set too large');
        }
        return $out;
    }

    public static function globToRegex(string $glob): string
    {
        $re = '';
        $len = strlen($glob);
        for ($i = 0; $i < $len; $i++) {
            $c = $glob[$i];
            if ($c === '*') {
                if (($glob[$i + 1] ?? '') === '*') {
                    $i++;
                    if (($glob[$i + 1] ?? '') === '/') {
                        $i++;
                        $re .= '(?:.*/)?';
                    } else {
                        $re .= '.*';
                    }
                } else {
                    $re .= '[^/]*';
                }
            } elseif ($c === '?') {
                $re .= '[^/]';
            } else {
                $re .= preg_quote($c, '#');
            }
        }
        return '#^' . $re . '$#';
    }
}
