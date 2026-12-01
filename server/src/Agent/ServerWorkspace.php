<?php

declare(strict_types=1);

namespace EasyDev\Agent;

use EasyDev\Db\Database;
use EasyDev\GitHub\RepoService;
use EasyDev\Support\Clock;
use EasyDev\Support\Config;

/**
 * Working copy of a task on the server, used by "auto" tasks where nobody's browser is open.
 * The repository at the task's base commit is extracted under storage/workspaces/{task}/,
 * and edits live in the file_snapshots table (the same place the browser saves to).
 */
class ServerWorkspace
{
    public const IGNORED_DIRS = ['node_modules', '.git', 'dist', 'build', '.next', '.nuxt', '.cache', 'coverage', '.turbo', 'vendor', '__pycache__', '.venv'];
    public const MAX_FILES = 20000;

    private ?array $snapshots = null;

    /** @param array<string,mixed> $task @param array<string,mixed> $repo */
    public function __construct(
        private Database $db,
        private array $task,
        private array $repo,
        private ?RepoService $repos = null,
        private ?string $dir = null,
    ) {
        $this->dir ??= Config::storageDir() . '/workspaces/' . (int) $task['id'] . '/repo';
    }

    public function root(): string
    {
        return (string) $this->dir;
    }

    /** Download and extract the repository if it is not there yet. */
    public function ensure(): void
    {
        if (is_dir($this->dir) && is_file(dirname($this->dir) . '/.ready')) {
            return;
        }
        if ($this->repos === null) {
            throw new \RuntimeException('No repository service available');
        }
        $base = dirname($this->dir);
        self::rmrf($base);
        if (!@mkdir($base, 0700, true) && !is_dir($base)) {
            throw new \RuntimeException('Cannot create workspace directory');
        }
        $tgz = $base . '/repo.tar.gz';
        $fh = fopen($tgz, 'wb');
        $this->repos->streamTarball((int) $this->repo['installation_id'], (string) $this->repo['owner'], (string) $this->repo['name'], (string) $this->task['base_sha'], static function (string $chunk) use ($fh): void {
            fwrite($fh, $chunk);
        });
        fclose($fh);
        $extract = $base . '/x';
        (new \PharData($tgz))->extractTo($extract, null, true);
        @unlink($tgz);
        $entries = array_values(array_diff((array) scandir($extract), ['.', '..']));
        $top = count($entries) === 1 && is_dir("$extract/{$entries[0]}") ? "$extract/{$entries[0]}" : $extract;
        rename($top, $this->dir);
        self::rmrf($extract);
        touch($base . '/.ready');
    }

    /** @return array<string, ?string> path => content (null = deleted) */
    private function snapshots(): array
    {
        if ($this->snapshots === null) {
            $this->snapshots = [];
            foreach ($this->db->all('SELECT path, content, deleted FROM file_snapshots WHERE task_id = ?', [$this->task['id']]) as $r) {
                $this->snapshots[(string) $r['path']] = (int) $r['deleted'] === 1 ? null : (string) base64_decode((string) $r['content'], true);
            }
        }
        return $this->snapshots;
    }

    public function exists(string $path): bool
    {
        $s = $this->snapshots();
        if (array_key_exists($path, $s)) {
            return $s[$path] !== null;
        }
        return $this->safeFile($path) !== null;
    }

    /** Resolves a repository file, refusing symlinks that point outside the workspace. */
    private function safeFile(string $path): ?string
    {
        $f = $this->dir . '/' . $path;
        if (!is_file($f)) {
            return null;
        }
        $real = realpath($f);
        $root = realpath((string) $this->dir);
        return $real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) ? $real : null;
    }

    public function read(string $path): ?string
    {
        $s = $this->snapshots();
        if (array_key_exists($path, $s)) {
            return $s[$path];
        }
        $f = $this->safeFile($path);
        return $f !== null ? (string) file_get_contents($f) : null;
    }

    public function write(string $path, ?string $content): void
    {
        $this->db->run('DELETE FROM file_snapshots WHERE task_id = ? AND path = ?', [$this->task['id'], $path]);
        $this->db->insert('file_snapshots', [
            'task_id' => $this->task['id'],
            'path' => $path,
            'content' => $content === null ? null : base64_encode($content),
            'deleted' => $content === null ? 1 : 0,
            'updated_at' => Clock::now(),
        ]);
        $this->snapshots = null;
    }

    private function original(string $path): ?string
    {
        $f = $this->safeFile($path);
        return $f !== null ? (string) file_get_contents($f) : null;
    }

    /** @return list<string> sorted file paths under $dir, skipping dependency/build folders */
    public function list(string $dir = ''): array
    {
        $out = [];
        $base = rtrim($this->dir . '/' . $dir, '/');
        if (is_dir($base)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                    static fn (\SplFileInfo $f) => !($f->isDir() && in_array($f->getFilename(), self::IGNORED_DIRS, true)),
                ),
            );
            foreach ($it as $f) {
                if ($f->isFile() && !$f->isLink()) {
                    $out[substr($f->getPathname(), strlen((string) $this->dir) + 1)] = true;
                    if (count($out) >= self::MAX_FILES) {
                        break;
                    }
                }
            }
        }
        $prefix = $dir === '' ? '' : rtrim($dir, '/') . '/';
        foreach ($this->snapshots() as $p => $c) {
            if ($prefix !== '' && !str_starts_with($p, $prefix)) {
                continue;
            }
            if ($c === null) {
                unset($out[$p]);
            } else {
                $out[$p] = true;
            }
        }
        $paths = array_keys($out);
        sort($paths);
        return $paths;
    }

    public function hasChanges(): bool
    {
        foreach ($this->snapshots() as $p => $c) {
            if ($this->original($p) !== $c) {
                return true;
            }
        }
        return false;
    }

    /** Unified-ish diff summary used to brief the PR writer. */
    public function diffSummary(): string
    {
        $out = [];
        foreach ($this->snapshots() as $p => $c) {
            $orig = $this->original($p);
            if ($orig === $c) {
                continue;
            }
            if ($c === null) {
                $out[] = "--- a/$p\n+++ /dev/null\n(deleted)";
            } elseif ($orig === null) {
                $out[] = "--- /dev/null\n+++ b/$p\n" . implode("\n", array_map(static fn ($l) => '+' . $l, explode("\n", mb_substr($c, 0, 8000))));
            } else {
                $out[] = "--- a/$p\n+++ b/$p\n" . self::lineDiff($orig, $c);
            }
        }
        return implode("\n\n", $out);
    }

    private static function lineDiff(string $a, string $b): string
    {
        $al = explode("\n", $a);
        $bl = explode("\n", $b);
        $start = 0;
        while ($start < count($al) && $start < count($bl) && $al[$start] === $bl[$start]) {
            $start++;
        }
        $ea = count($al) - 1;
        $eb = count($bl) - 1;
        while ($ea >= $start && $eb >= $start && $al[$ea] === $bl[$eb]) {
            $ea--;
            $eb--;
        }
        $lines = ["@@ line " . ($start + 1) . " @@"];
        for ($i = $start; $i <= $ea; $i++) {
            $lines[] = '-' . $al[$i];
        }
        for ($i = $start; $i <= $eb; $i++) {
            $lines[] = '+' . $bl[$i];
        }
        return mb_substr(implode("\n", $lines), 0, 12000);
    }

    public static function remove(int $taskId): void
    {
        self::rmrf(Config::storageDir() . '/workspaces/' . $taskId);
    }

    private static function rmrf(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            @unlink($path);
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($path);
    }
}
