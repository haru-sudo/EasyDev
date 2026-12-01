<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\Agent\AutoRunner;
use EasyDev\Agent\ServerTools;
use EasyDev\Agent\ServerWorkspace;
use EasyDev\App;
use EasyDev\Claude\ModelGateway;
use EasyDev\GitHub\PathPolicy;
use EasyDev\GitHub\PullRequests;
use EasyDev\GitHub\RepoService;
use EasyDev\Support\Config;
use EasyDev\Support\Crypto;
use EasyDev\Tests\Support\FakeGitHubState;
use EasyDev\Tests\Support\FakePullRequests;
use EasyDev\Tests\Support\FakeRepoService;
use EasyDev\Tests\Support\ScriptedGateway;
use EasyDev\Tests\Support\TestDb;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FakeGitHub.php';

final class AutoRunnerTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        $this->storage = sys_get_temp_dir() . '/easydev-test-' . bin2hex(random_bytes(4));
        mkdir($this->storage, 0700, true);
        putenv('EASYDEV_STORAGE=' . $this->storage);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->storage));
        putenv('EASYDEV_STORAGE');
    }

    private function app(): App
    {
        $app = new class (Config::fromArray(['app_secret' => base64_encode(str_repeat('k', 32))])) extends App {
            public function repos(): RepoService
            {
                return new FakeRepoService(dirname(__DIR__, 3) . '/examples/web-app');
            }

            public function pullRequests(): PullRequests
            {
                return new FakePullRequests();
            }

            public function gateway(): ModelGateway
            {
                return new ScriptedGateway();
            }
        };
        $app->setDb(TestDb::create());
        return $app;
    }

    /** @return array{App,int} */
    private function task(string $kind = 'change'): array
    {
        $app = $this->app();
        $db = $app->db();
        $uid = TestDb::user($db, ['name' => '新メンバー']);
        $repoId = $db->insert('repositories', ['owner' => 'org', 'name' => 'site', 'installation_id' => 1, 'base_branch' => 'main', 'protected_paths' => json_encode(PathPolicy::DEFAULT_PROTECTED), 'enabled' => 1, 'created_at' => time()]);
        $id = $db->insert('tasks', ['user_id' => $uid, 'repository_id' => $repoId, 'title' => 'お知らせを目立たせたい', 'request' => 'お知らせを目立たせたい', 'base_branch' => 'main', 'base_sha' => 'base000', 'branch' => 'easydev/1-x', 'state' => 'drafting', 'mode' => 'auto', 'kind' => $kind, 'auto_state' => 'queued', 'created_at' => time(), 'updated_at' => time()]);
        return [$app, $id];
    }

    public function testAutoRunEditsFilesAndOpensPullRequest(): void
    {
        [$app, $id] = $this->task();
        $state = (new AutoRunner($app))->runTask($id, 30);
        $this->assertSame('done', $state);
        $task = $app->db()->one('SELECT * FROM tasks WHERE id = ?', [$id]);
        $this->assertSame(1, (int) $task['pr_number']);
        $this->assertSame('submitted', $task['state']);
        $gh = FakeGitHubState::load();
        $this->assertStringContainsString('📢 News', $gh['commits'][0]['files']['public/index.html']);
        $this->assertStringContainsString('AI-generated proposal', $gh['prs']['1']['body']);
        $this->assertStringContainsString('> お知らせを目立たせたい', $gh['prs']['1']['body']);
        $this->assertFalse(is_dir($this->storage . "/workspaces/$id"), 'workspace removed after submit');
        // A second run does nothing.
        $this->assertSame('done', (new AutoRunner($app))->runTask($id, 5));
    }

    public function testNewAppMayWriteItsOwnPreviewConfig(): void
    {
        [$app, $id] = $this->task('new_app');
        $this->assertSame('done', (new AutoRunner($app))->runTask($id, 30));
        $files = FakeGitHubState::load()['commits'][0]['files'];
        $this->assertArrayHasKey('.easydev.yml', $files);
        $this->assertArrayHasKey('index.html', $files);
    }

    public function testLeasePreventsConcurrentRuns(): void
    {
        [$app, $id] = $this->task();
        $app->db()->update('tasks', ['auto_lease_until' => time() + 100, 'auto_state' => 'running'], 'id = ?', [$id]);
        $this->assertSame('running', (new AutoRunner($app))->runTask($id, 5));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM messages WHERE task_id = ?', [$id]));
    }

    public function testServerToolsRespectPolicyAndSymlinks(): void
    {
        [$app, $id] = $this->task();
        $db = $app->db();
        $task = $db->one('SELECT * FROM tasks WHERE id = ?', [$id]);
        $repo = $db->one('SELECT * FROM repositories WHERE id = ?', [$task['repository_id']]);
        $ws = new ServerWorkspace($db, $task, $repo, $app->repos());
        $ws->ensure();
        symlink('/etc/passwd', $ws->root() . '/leak.txt');
        $tools = new ServerTools($ws, new PathPolicy());
        $this->assertTrue($tools->execute(['id' => '1', 'name' => 'read_file', 'input' => ['path' => 'leak.txt']])['is_error'] ?? false);
        $this->assertTrue($tools->execute(['id' => '2', 'name' => 'write_file', 'input' => ['path' => '.github/workflows/x.yml', 'content' => 'x']])['is_error'] ?? false);
        $this->assertTrue($tools->execute(['id' => '3', 'name' => 'read_file', 'input' => ['path' => '../config.php']])['is_error'] ?? false);
        $list = $tools->execute(['id' => '4', 'name' => 'list_files', 'input' => ['path' => '.', 'depth' => 1]])['content'];
        $this->assertStringContainsString('server.js', $list);
        $this->assertStringNotContainsString('leak.txt', $list);
        $r = $tools->execute(['id' => '5', 'name' => 'edit_file', 'input' => ['path' => 'server.js', 'old_text' => 'const http', 'new_text' => 'const  http']]);
        $this->assertArrayNotHasKey('is_error', $r);
        $this->assertTrue($ws->hasChanges());
        $this->assertStringContainsString('+const  http', $ws->diffSummary());
        $this->assertStringContainsString('server.js:', $tools->execute(['id' => '6', 'name' => 'search', 'input' => ['pattern' => 'createServer']])['content']);
    }
}
