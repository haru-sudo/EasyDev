<?php

declare(strict_types=1);

namespace EasyDev\Agent;

use EasyDev\GitHub\PathPolicy;

/** Server-side implementations of the file tools (same behaviour as web/src/agent/tools.ts). */
final class ServerTools
{
    public const NAMES = ['list_files', 'read_file', 'search', 'write_file', 'edit_file', 'delete_file'];

    public function __construct(private ServerWorkspace $ws, private PathPolicy $policy) {}

    /**
     * @param array<string,mixed> $call tool_use block
     * @return array{tool_use_id:string, content:string, is_error?:bool, wrote?:bool}
     */
    public function execute(array $call): array
    {
        $id = (string) ($call['id'] ?? '');
        $in = is_array($call['input'] ?? null) ? $call['input'] : [];
        try {
            $content = match ((string) ($call['name'] ?? '')) {
                'list_files' => $this->listFiles($in),
                'read_file' => $this->readFile($in),
                'search' => $this->search($in),
                'write_file' => $this->writeFile($in),
                'edit_file' => $this->editFile($in),
                'delete_file' => $this->deleteFile($in),
                default => throw new \InvalidArgumentException('Unknown tool: ' . ($call['name'] ?? '')),
            };
            return ['tool_use_id' => $id, 'content' => $content, 'wrote' => in_array($call['name'], ['write_file', 'edit_file', 'delete_file'], true)];
        } catch (\Throwable $e) {
            return ['tool_use_id' => $id, 'content' => 'Error: ' . $e->getMessage(), 'is_error' => true];
        }
    }

    private function path(mixed $p, bool $allowRoot = false): string
    {
        if (!is_string($p) || trim($p) === '') {
            throw new \InvalidArgumentException('path is required');
        }
        $p = trim($p);
        if ($allowRoot && ($p === '.' || $p === './' || $p === '/')) {
            return '';
        }
        return $this->policy->normalize(ltrim($p, '/'));
    }

    private function writable(string $path): void
    {
        if ($this->policy->isProtected($path)) {
            throw new \InvalidArgumentException("\"$path\" is protected by the administrator and cannot be changed. Explain this in your summary instead.");
        }
    }

    private static function str(array $in, string $k): string
    {
        if (!isset($in[$k]) || !is_string($in[$k])) {
            throw new \InvalidArgumentException("\"$k\" must be a string");
        }
        return $in[$k];
    }

    private function text(string $path): string
    {
        $c = $this->ws->read($path);
        if ($c === null) {
            throw new \InvalidArgumentException("File not found: $path");
        }
        if (str_contains(substr($c, 0, 8000), "\0") || !mb_check_encoding($c, 'UTF-8')) {
            throw new \InvalidArgumentException('This is a binary file and cannot be shown as text.');
        }
        return $c;
    }

    private function listFiles(array $in): string
    {
        $dir = $this->path($in['path'] ?? '.', true);
        $depth = max(1, min(4, (int) ($in['depth'] ?? 2)));
        $paths = $this->ws->list($dir);
        if ($dir !== '' && $paths === []) {
            throw new \InvalidArgumentException("Folder not found: $dir");
        }
        $prefix = $dir === '' ? '' : $dir . '/';
        $lines = [];
        foreach ($paths as $p) {
            $rel = explode('/', substr($p, strlen($prefix)));
            for ($d = 1; $d <= min($depth, count($rel)); $d++) {
                $lines[implode('/', array_slice($rel, 0, $d)) . ($d === count($rel) ? '' : '/')] = true;
            }
        }
        $keys = array_keys($lines);
        sort($keys);
        if (count($keys) > 800) {
            return implode("\n", array_slice($keys, 0, 800)) . "\n... (" . (count($keys) - 800) . ' more entries; list a sub-folder)';
        }
        return $keys === [] ? '(empty)' : implode("\n", $keys);
    }

    private function readFile(array $in): string
    {
        $path = $this->path($in['path'] ?? null);
        $lines = explode("\n", $this->text($path));
        $start = max(1, (int) ($in['start_line'] ?? 1));
        $end = min(count($lines), (int) ($in['end_line'] ?? min(count($lines), $start + 1499)));
        $body = [];
        for ($i = $start; $i <= $end; $i++) {
            $body[] = str_pad((string) $i, 5, ' ', STR_PAD_LEFT) . '  ' . $lines[$i - 1];
        }
        $more = $end < count($lines) ? "\n... (" . (count($lines) - $end) . " more lines; use start_line=" . ($end + 1) . ')' : '';
        return "$path (lines $start-$end of " . count($lines) . ")\n" . implode("\n", $body) . $more;
    }

    private function search(array $in): string
    {
        $pattern = self::str($in, 'pattern');
        $re = '/' . str_replace('/', '\/', $pattern) . '/iu';
        if (@preg_match($re, '') === false) {
            throw new \InvalidArgumentException('Invalid regular expression');
        }
        $dir = isset($in['path']) ? $this->path($in['path'], true) : '';
        $glob = isset($in['glob']) && is_string($in['glob']) && $in['glob'] !== '' ? PathPolicy::globToRegex($in['glob']) : null;
        $hits = [];
        foreach ($this->ws->list($dir) as $p) {
            if ($glob !== null && !preg_match($glob, $p) && !preg_match($glob, basename($p))) {
                continue;
            }
            $c = $this->ws->read($p);
            if ($c === null || strlen($c) > 2_000_000 || str_contains(substr($c, 0, 8000), "\0")) {
                continue;
            }
            foreach (explode("\n", $c) as $n => $line) {
                if (@preg_match($re, $line)) {
                    $hits[] = "$p:" . ($n + 1) . ': ' . mb_substr($line, 0, 300);
                    if (count($hits) >= 200) {
                        break 2;
                    }
                }
            }
        }
        return $hits === [] ? 'No matches.' : implode("\n", $hits) . (count($hits) >= 200 ? "\n... (more matches; narrow the search)" : '');
    }

    private function writeFile(array $in): string
    {
        $path = $this->path($in['path'] ?? null);
        $this->writable($path);
        $content = self::str($in, 'content');
        if (strlen($content) > PathPolicy::MAX_FILE_BYTES) {
            throw new \InvalidArgumentException('File too large');
        }
        $existed = $this->ws->exists($path);
        $this->ws->write($path, $content);
        return ($existed ? 'Updated' : 'Created') . " $path (" . count(explode("\n", $content)) . ' lines).';
    }

    private function editFile(array $in): string
    {
        $path = $this->path($in['path'] ?? null);
        $this->writable($path);
        $old = self::str($in, 'old_text');
        $new = self::str($in, 'new_text');
        if ($old === '') {
            throw new \InvalidArgumentException('old_text must not be empty');
        }
        $text = $this->text($path);
        $first = strpos($text, $old);
        if ($first === false) {
            throw new \InvalidArgumentException('old_text was not found in the file. Read the file again and copy the text exactly.');
        }
        if (strpos($text, $old, $first + 1) !== false) {
            throw new \InvalidArgumentException('old_text appears more than once. Include more surrounding lines so it is unique.');
        }
        $this->ws->write($path, substr($text, 0, $first) . $new . substr($text, $first + strlen($old)));
        return "Edited $path.";
    }

    private function deleteFile(array $in): string
    {
        $path = $this->path($in['path'] ?? null);
        $this->writable($path);
        if (!$this->ws->exists($path)) {
            throw new \InvalidArgumentException("File not found: $path");
        }
        $this->ws->write($path, null);
        return "Deleted $path.";
    }
}
