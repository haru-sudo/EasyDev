<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Auth\Users;
use EasyDev\Claude\SpecWriter;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;
use EasyDev\Support\Clock;

/** "Please build new software" requests: member → admin approval → repository → AI first version. */
final class AppRequestController extends Controller
{
    public const FIELDS = ['purpose' => 4000, 'users' => 2000, 'features' => 6000, 'platform' => 40, 'notes' => 4000];
    public const PLATFORMS = ['web', 'slack-bot', 'other'];

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private function view(array $r, ?array $task = null): array
    {
        return [
            'id' => (int) $r['id'],
            'title' => $r['title'],
            'details' => json_decode((string) $r['details'], true) ?: [],
            'spec' => $r['spec'],
            'suggestedRepoName' => json_decode((string) $r['details'], true)['_repo_name'] ?? null,
            'status' => $r['status'],
            'adminNote' => $r['admin_note'],
            'repositoryId' => $r['repository_id'] !== null ? (int) $r['repository_id'] : null,
            'taskId' => $r['task_id'] !== null ? (int) $r['task_id'] : null,
            'task' => $task ? TaskController::taskSummary($task) : null,
            'userName' => $r['user_name'] ?? null,
            'createdAt' => (int) $r['created_at'],
            'updatedAt' => (int) $r['updated_at'],
        ];
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private function withTasks(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $task = $r['task_id'] ? $this->app->db()->one('SELECT t.*, re.owner, re.name AS repo_name FROM tasks t JOIN repositories re ON re.id = t.repository_id WHERE t.id = ?', [$r['task_id']]) : null;
            $out[] = $this->view($r, $task);
        }
        return $out;
    }

    public function list(Request $req): Response
    {
        $u = $this->requireUser();
        return Response::json(['requests' => $this->withTasks($this->app->db()->all('SELECT * FROM app_requests WHERE user_id = ? ORDER BY updated_at DESC', [$u['id']]))]);
    }

    public function show(Request $req): Response
    {
        $u = $this->requireUser();
        $r = $this->app->db()->one('SELECT a.*, u.name AS user_name FROM app_requests a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$req->intParam('id')]) ?? throw HttpException::notFound();
        if ((int) $r['user_id'] !== (int) $u['id'] && $u['role'] !== Users::ROLE_ADMIN) {
            throw HttpException::notFound();
        }
        return Response::json(['request' => $this->withTasks([$r])[0]]);
    }

    public function create(Request $req): Response
    {
        $u = $this->requireUser();
        $title = self::str($req->input('title'), 120);
        $details = [];
        foreach (self::FIELDS as $k => $max) {
            $details[$k] = self::str($req->input($k), $max);
        }
        if (!in_array($details['platform'], self::PLATFORMS, true)) {
            $details['platform'] = 'other';
        }
        if ($title === '' || mb_strlen($details['purpose']) < 4) {
            throw HttpException::badRequest('Please enter a name and what the software is for.', 'incomplete');
        }
        $spec = null;
        if ($this->app->settings()->has('anthropic_api_key') && $this->app->usage()->allowed($u)) {
            $spec = (new SpecWriter($this->app->gateway(), $this->app->settings(), $this->app->usage()))->write(['name' => $title] + $details, $u);
        }
        if ($spec !== null) {
            $details['_repo_name'] = $spec['repo_name'];
        }
        $now = Clock::now();
        $id = $this->app->db()->insert('app_requests', [
            'user_id' => $u['id'],
            'title' => $title,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            'spec' => $spec['spec'] ?? null,
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $row = $this->app->db()->one('SELECT * FROM app_requests WHERE id = ?', [$id]);
        $this->app->notifier()->appRequestCreated($row, $u);
        return Response::json(['id' => $id]);
    }

    public function adminList(Request $req): Response
    {
        $this->requireAdmin();
        $rows = $this->app->db()->all("SELECT a.*, u.name AS user_name FROM app_requests a JOIN users u ON u.id = a.user_id ORDER BY CASE a.status WHEN 'pending' THEN 0 ELSE 1 END, a.updated_at DESC LIMIT 200");
        return Response::json(['requests' => $this->withTasks($rows)]);
    }

    public function reject(Request $req): Response
    {
        $this->requireAdmin();
        $r = $this->load($req);
        $this->app->db()->update('app_requests', ['status' => 'rejected', 'admin_note' => self::str($req->input('note'), 2000), 'updated_at' => Clock::now()], 'id = ?', [$r['id']]);
        $r = $this->load($req);
        $this->app->notifier()->appRequestDecided($r, false);
        return Response::json(['ok' => true]);
    }

    /** Approve: attach a (new, registered) repository and start building the first version. */
    public function start(Request $req): Response
    {
        $this->requireAdmin();
        $r = $this->load($req);
        if (!in_array($r['status'], ['pending', 'approved'], true)) {
            throw HttpException::badRequest('This request has already been handled.', 'already_handled');
        }
        $repo = $this->app->db()->one('SELECT * FROM repositories WHERE id = ?', [(int) $req->input('repositoryId')]) ?? throw HttpException::badRequest('Choose a registered repository.', 'no_repository');
        $requester = $this->app->users()->find((int) $r['user_id']) ?? throw HttpException::notFound();
        $mode = $req->input('mode') === 'chat' ? 'chat' : 'auto';
        $spec = trim(self::str($req->input('spec'), 20000)) ?: (string) ($r['spec'] ?? '');
        $details = json_decode((string) $r['details'], true) ?: [];
        $request = "# {$r['title']}\n\n" . ($spec !== '' ? $spec : self::detailsText($details));
        $note = self::str($req->input('note'), 2000);
        if ($note !== '') {
            $request .= "\n\n## Notes from the administrator\n" . $note;
        }
        $tasks = new TaskController($this->app);
        $taskId = $tasks->createTask($requester, $repo, $request, $mode, 'new_app', (string) $r['title']);
        $this->app->db()->update('app_requests', ['status' => 'building', 'repository_id' => $repo['id'], 'task_id' => $taskId, 'spec' => $spec !== '' ? $spec : $r['spec'], 'admin_note' => $note ?: $r['admin_note'], 'updated_at' => Clock::now()], 'id = ?', [$r['id']]);
        $this->app->notifier()->appRequestDecided($this->load($req), true);
        $response = Response::json(['taskId' => $taskId]);
        if ($mode === 'auto') {
            $tasks->startAuto($taskId, $response);
        }
        return $response;
    }

    /** @return array<string,mixed> */
    private function load(Request $req): array
    {
        return $this->app->db()->one('SELECT * FROM app_requests WHERE id = ?', [$req->intParam('id')]) ?? throw HttpException::notFound();
    }

    /** @param array<string,string> $d */
    private static function detailsText(array $d): string
    {
        $labels = ['purpose' => 'Purpose', 'users' => 'Users', 'features' => 'Features', 'platform' => 'Platform', 'notes' => 'Notes'];
        $out = [];
        foreach ($labels as $k => $label) {
            if (!empty($d[$k])) {
                $out[] = "## $label\n" . $d[$k];
            }
        }
        return implode("\n\n", $out);
    }
}
