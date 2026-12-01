<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Auth\Providers\Presets;
use EasyDev\Auth\Session;
use EasyDev\Auth\Users;
use EasyDev\Claude\ModelOptions;
use EasyDev\GitHub\Manifest;
use EasyDev\GitHub\PathPolicy;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;
use EasyDev\Slack\ManifestBuilder;
use EasyDev\Support\Clock;

final class AdminController extends Controller
{
    private const PLAIN_SETTINGS = ['site_name', 'claude_model', 'claude_effort', 'claude_fallbacks', 'default_daily_token_limit', 'auto_approve_users', 'allowed_email_domains', 'default_locale', 'github_app_id', 'webcontainer_api_key', 'source_url'];
    private const SECRET_SETTINGS = ['anthropic_api_key', 'slack_bot_token', 'slack_signing_secret', 'github_private_key', 'github_webhook_secret'];

    // ---- Settings ---------------------------------------------------------

    public function settings(Request $req): Response
    {
        $this->requireAdmin();
        $s = $this->app->settings();
        return Response::json([
            'settings' => $s->publicView() + [
                'github_app_slug' => $s->get('github_app_slug'),
                'github_bot_login' => $s->get('github_bot_login'),
            ],
            'models' => ModelOptions::MODELS,
            'efforts' => ModelOptions::EFFORTS,
            'urls' => [
                'base' => $this->app->baseUrl(),
                'webhook' => $this->app->baseUrl() . '/api/github/webhook',
            ],
        ]);
    }

    public function updateSettings(Request $req): Response
    {
        $this->requireAdmin();
        $s = $this->app->settings();
        $in = $req->json();
        foreach (self::PLAIN_SETTINGS as $k) {
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $v = self::str($in[$k], 500);
            if ($k === 'claude_effort' && !in_array($v, ModelOptions::EFFORTS, true)) {
                continue;
            }
            if ($k === 'default_locale' && !in_array($v, ['ja', 'en'], true)) {
                continue;
            }
            if (in_array($k, ['claude_fallbacks', 'auto_approve_users'], true)) {
                $v = in_array($in[$k], [true, '1', 1], true) ? '1' : '0';
            }
            if ($k === 'default_daily_token_limit') {
                $v = (string) max(0, (int) $v);
            }
            if ($k === 'claude_model' && !preg_match('/^[a-z0-9.\-]{3,80}$/', $v)) {
                continue;
            }
            if ($k === 'source_url' && $v !== '' && !preg_match('#^https?://#', $v)) {
                continue;
            }
            $s->set($k, $v);
        }
        foreach (self::SECRET_SETTINGS as $k) {
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $v = is_string($in[$k]) ? trim($in[$k]) : '';
            // An empty string means "keep"; explicit null clears it.
            if ($in[$k] === null) {
                $s->set($k, null);
            } elseif ($v !== '') {
                $s->set($k, $v);
            }
        }
        return $this->settings($req);
    }

    public function testClaude(Request $req): Response
    {
        $this->requireAdmin();
        try {
            $opts = ModelOptions::forSettings($this->app->settings());
            $msg = $this->app->gateway()->create($opts + [
                'maxTokens' => 1024,
                'messages' => [['role' => 'user', 'content' => 'Reply with the single word: OK']],
            ]);
            return Response::json(['ok' => true, 'model' => $msg['model'] ?? null]);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    // ---- Login providers ---------------------------------------------------

    public function providers(Request $req): Response
    {
        $this->requireAdmin();
        $rows = $this->app->db()->all('SELECT * FROM auth_providers ORDER BY sort, id');
        $base = $this->app->baseUrl();
        return Response::json([
            'presets' => array_map(static fn ($p) => ['label' => $p['label'], 'restrictions' => $p['restrictions'], 'docs' => $p['docs'], 'kind' => $p['kind']], Presets::all()),
            'providers' => array_map(static fn ($r) => [
                'id' => (int) $r['id'],
                'type' => $r['type'],
                'name' => $r['name'],
                'clientId' => $r['client_id'],
                'clientSecretSet' => !empty($r['client_secret_enc']),
                'config' => json_decode((string) $r['config'], true) ?: new \stdClass(),
                'enabled' => (int) $r['enabled'] === 1,
                'sort' => (int) $r['sort'],
                'callbackUrl' => $base . '/auth/' . $r['id'] . '/callback',
            ], $rows),
        ]);
    }

    public function createProvider(Request $req): Response
    {
        $this->requireAdmin();
        $type = self::str($req->input('type'), 30);
        $preset = Presets::get($type) ?? throw HttpException::badRequest('Unknown provider type');
        $name = self::str($req->input('name'), 60) ?: (string) $preset['label'];
        $id = $this->app->db()->insert('auth_providers', [
            'type' => $type,
            'name' => $name,
            'config' => '{}',
            'enabled' => 0,
            'sort' => (int) $this->app->db()->value('SELECT COUNT(*) FROM auth_providers'),
            'created_at' => Clock::now(),
        ]);
        return Response::json(['id' => $id] + json_decode($this->providers($req)->body, true));
    }

    public function updateProvider(Request $req): Response
    {
        $this->requireAdmin();
        $id = $req->intParam('id');
        $row = $this->app->db()->one('SELECT * FROM auth_providers WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        $preset = Presets::get((string) $row['type']);
        $in = $req->json();
        $update = [];
        if (isset($in['name'])) {
            $update['name'] = self::str($in['name'], 60) ?: $row['name'];
        }
        if (isset($in['clientId'])) {
            $update['client_id'] = self::str($in['clientId'], 500);
        }
        if (isset($in['clientSecret']) && is_string($in['clientSecret']) && $in['clientSecret'] !== '') {
            $update['client_secret_enc'] = $this->app->crypto()->encrypt(trim($in['clientSecret']));
        }
        if (isset($in['config']) && is_array($in['config'])) {
            $allowed = [...($preset['restrictions'] ?? []), 'allowed_email_domains', 'discovery_url', 'scopes'];
            $cfg = [];
            foreach ($allowed as $k) {
                if (isset($in['config'][$k]) && is_scalar($in['config'][$k])) {
                    $cfg[$k] = self::str($in['config'][$k], 500);
                }
            }
            if (!empty($cfg['discovery_url']) && !str_starts_with($cfg['discovery_url'], 'https://')) {
                throw HttpException::badRequest('Discovery URL must start with https://');
            }
            $update['config'] = json_encode($cfg);
        }
        if (isset($in['sort'])) {
            $update['sort'] = (int) $in['sort'];
        }
        if (isset($in['enabled'])) {
            $enable = (bool) $in['enabled'];
            $clientId = $update['client_id'] ?? $row['client_id'];
            $secret = $update['client_secret_enc'] ?? $row['client_secret_enc'];
            if ($enable && (empty($clientId) || empty($secret))) {
                throw HttpException::badRequest('Enter the client ID and secret before enabling this login method.', 'missing_credentials');
            }
            if ($enable && $row['type'] === 'oidc' && empty(json_decode((string) ($update['config'] ?? $row['config']), true)['discovery_url'])) {
                throw HttpException::badRequest('Enter the discovery URL first.', 'missing_discovery');
            }
            $update['enabled'] = $enable ? 1 : 0;
        }
        if ($update !== []) {
            $this->app->db()->update('auth_providers', $update, 'id = ?', [$id]);
        }
        return $this->providers($req);
    }

    public function deleteProvider(Request $req): Response
    {
        $this->requireAdmin();
        $id = $req->intParam('id');
        $this->app->db()->run('DELETE FROM user_identities WHERE provider_id = ?', [$id]);
        $this->app->db()->run('DELETE FROM auth_providers WHERE id = ?', [$id]);
        return $this->providers($req);
    }

    // ---- Users & usage ------------------------------------------------------

    public function users(Request $req): Response
    {
        $this->requireAdmin();
        $rows = $this->app->db()->all('SELECT * FROM users ORDER BY CASE status WHEN \'pending\' THEN 0 ELSE 1 END, id');
        $usage = $this->app->usage();
        $ids = $this->app->db()->all('SELECT i.user_id, p.type, p.name FROM user_identities i JOIN auth_providers p ON p.id = i.provider_id');
        $byUser = [];
        foreach ($ids as $i) {
            $byUser[(int) $i['user_id']][] = $i['name'];
        }
        return Response::json(['defaultLimit' => (int) $this->app->settings()->get('default_daily_token_limit'), 'users' => array_map(static fn ($u) => Users::toPublic($u) + [
            'usedToday' => $usage->usedToday((int) $u['id']),
            'limit' => $usage->dailyLimit($u),
            'logins' => $byUser[(int) $u['id']] ?? [],
        ], $rows)]);
    }

    public function updateUser(Request $req): Response
    {
        $me = $this->requireAdmin();
        $id = $req->intParam('id');
        $user = $this->app->users()->find($id) ?? throw HttpException::notFound();
        $in = $req->json();
        $update = [];
        if (isset($in['status']) && in_array($in['status'], [Users::STATUS_ACTIVE, Users::STATUS_PENDING, Users::STATUS_DISABLED], true)) {
            $update['status'] = $in['status'];
        }
        if (isset($in['role']) && in_array($in['role'], [Users::ROLE_ADMIN, Users::ROLE_MEMBER], true)) {
            $update['role'] = $in['role'];
        }
        if (array_key_exists('dailyTokenLimit', $in)) {
            $update['daily_token_limit'] = $in['dailyTokenLimit'] === null || $in['dailyTokenLimit'] === '' ? null : max(0, (int) $in['dailyTokenLimit']);
        }
        if ((int) $me['id'] === $id && ((isset($update['role']) && $update['role'] !== Users::ROLE_ADMIN) || (isset($update['status']) && $update['status'] !== Users::STATUS_ACTIVE))) {
            throw HttpException::badRequest('You cannot remove your own administrator access.', 'self_demote');
        }
        if ($update !== []) {
            $this->app->db()->update('users', $update, 'id = ?', [$id]);
        }
        return $this->users($req);
    }

    /** Set the same daily limit for everyone: becomes the default and clears per-user overrides. */
    public function bulkLimit(Request $req): Response
    {
        $this->requireAdmin();
        $limit = $req->input('limit');
        if (!is_numeric($limit) || (int) $limit < 0) {
            throw HttpException::badRequest('Enter 0 or a positive number.', 'invalid_limit');
        }
        $this->app->settings()->set('default_daily_token_limit', (string) (int) $limit);
        $this->app->db()->run('UPDATE users SET daily_token_limit = NULL');
        return $this->users($req);
    }

    public function usage(Request $req): Response
    {
        $this->requireAdmin();
        return Response::json(['usage' => $this->app->usage()->summary(30)]);
    }

    public function tasks(Request $req): Response
    {
        $this->requireAdmin();
        $rows = $this->app->db()->all('SELECT t.*, u.name AS user_name, r.owner, r.name AS repo_name FROM tasks t JOIN users u ON u.id = t.user_id JOIN repositories r ON r.id = t.repository_id ORDER BY t.updated_at DESC LIMIT 200');
        return Response::json(['tasks' => array_map(static fn ($t) => TaskController::taskSummary($t) + ['userName' => $t['user_name']], $rows)]);
    }

    // ---- GitHub -------------------------------------------------------------

    public function githubManifest(Request $req): Response
    {
        $this->requireAdmin();
        $org = self::str($req->input('org'), 100);
        $state = bin2hex(random_bytes(16));
        Session::set('gh_manifest_state', $state);
        return Response::json([
            'url' => Manifest::targetUrl($org !== '' ? $org : null) . '?state=' . $state,
            'manifest' => Manifest::build($this->app->baseUrl(), (string) $this->app->settings()->get('site_name')),
        ]);
    }

    public function githubManifestCallback(Request $req): Response
    {
        $this->requireAdmin();
        $expected = (string) Session::pull('gh_manifest_state');
        if ($expected === '' || !hash_equals($expected, (string) $req->query('state', ''))) {
            return Response::redirect($this->app->baseUrl() . '/admin/github?error=state');
        }
        $code = (string) $req->query('code', '');
        $r = $this->app->http()->request('POST', 'https://api.github.com/app-manifests/' . rawurlencode($code) . '/conversions', ['Accept' => 'application/vnd.github+json']);
        if ($r['status'] !== 201 || !is_array($r['json'])) {
            return Response::redirect($this->app->baseUrl() . '/admin/github?error=conversion');
        }
        $j = $r['json'];
        $s = $this->app->settings();
        $s->set('github_app_id', (string) $j['id']);
        $s->set('github_app_slug', (string) $j['slug']);
        $s->set('github_bot_login', $j['slug'] . '[bot]');
        $s->set('github_private_key', (string) $j['pem']);
        $s->set('github_webhook_secret', (string) $j['webhook_secret']);
        $s->set('github_client_id', (string) ($j['client_id'] ?? ''));
        $s->set('github_client_secret', (string) ($j['client_secret'] ?? ''));
        return Response::redirect('https://github.com/apps/' . rawurlencode((string) $j['slug']) . '/installations/new');
    }

    public function githubInstallations(Request $req): Response
    {
        $this->requireAdmin();
        $gh = $this->app->github();
        if (!$gh->isConfigured()) {
            return Response::json(['configured' => false, 'installations' => []]);
        }
        $registered = [];
        foreach ($this->app->db()->all('SELECT owner, name FROM repositories') as $r) {
            $registered[strtolower($r['owner'] . '/' . $r['name'])] = true;
        }
        $out = [];
        foreach ($gh->installations() as $inst) {
            $repos = [];
            try {
                foreach ($gh->installationRepositories((int) $inst['id']) as $repo) {
                    $repos[] = [
                        'owner' => $repo['owner']['login'],
                        'name' => $repo['name'],
                        'private' => (bool) $repo['private'],
                        'defaultBranch' => $repo['default_branch'],
                        'description' => $repo['description'],
                        'registered' => isset($registered[strtolower($repo['full_name'])]),
                    ];
                }
            } catch (\Throwable $e) {
                error_log('[easydev] ' . $e->getMessage());
            }
            $out[] = ['id' => (int) $inst['id'], 'account' => $inst['account']['login'] ?? '', 'repositories' => $repos];
        }
        return Response::json([
            'configured' => true,
            'slug' => $this->app->settings()->get('github_app_slug'),
            'installUrl' => $this->app->settings()->get('github_app_slug') ? 'https://github.com/apps/' . $this->app->settings()->get('github_app_slug') . '/installations/new' : null,
            'installations' => $out,
        ]);
    }

    // ---- Repositories -------------------------------------------------------

    public function repositories(Request $req): Response
    {
        $this->requireAdmin();
        $rows = $this->app->db()->all('SELECT * FROM repositories ORDER BY owner, name');
        return Response::json(['repositories' => array_map([self::class, 'repoAdminView'], $rows)]);
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    public static function repoAdminView(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'owner' => $r['owner'],
            'name' => $r['name'],
            'installationId' => (int) $r['installation_id'],
            'baseBranch' => $r['base_branch'],
            'description' => $r['description'],
            'guidance' => $r['guidance'],
            'protectedPaths' => PathPolicy::forRepository($r['protected_paths'])->protectedPatterns(),
            'previewConfig' => $r['preview_config'],
            'enabled' => (int) $r['enabled'] === 1,
        ];
    }

    public function addRepository(Request $req): Response
    {
        $this->requireAdmin();
        $inst = (int) $req->input('installationId');
        $owner = self::str($req->input('owner'), 100);
        $name = self::str($req->input('name'), 100);
        $info = $this->app->repos()->repository($inst, $owner, $name);
        $this->app->db()->insertIgnore('repositories', [
            'owner' => $info['owner']['login'],
            'name' => $info['name'],
            'installation_id' => $inst,
            'base_branch' => $info['default_branch'],
            'description' => $info['description'],
            'protected_paths' => json_encode(PathPolicy::DEFAULT_PROTECTED),
            'enabled' => 1,
            'created_at' => Clock::now(),
        ]);
        return $this->repositories($req);
    }

    public function updateRepository(Request $req): Response
    {
        $this->requireAdmin();
        $id = $req->intParam('id');
        $this->app->db()->one('SELECT id FROM repositories WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        $in = $req->json();
        $update = [];
        foreach (['baseBranch' => 'base_branch', 'description' => 'description', 'guidance' => 'guidance', 'previewConfig' => 'preview_config'] as $k => $col) {
            if (array_key_exists($k, $in)) {
                $update[$col] = self::str($in[$k], 20000);
            }
        }
        if (isset($update['base_branch']) && $update['base_branch'] === '') {
            unset($update['base_branch']);
        }
        if (isset($in['protectedPaths']) && is_array($in['protectedPaths'])) {
            $update['protected_paths'] = json_encode(array_values(array_filter(array_map(static fn ($p) => self::str($p, 300), $in['protectedPaths']))));
        }
        if (isset($in['enabled'])) {
            $update['enabled'] = $in['enabled'] ? 1 : 0;
        }
        if ($update !== []) {
            $this->app->db()->update('repositories', $update, 'id = ?', [$id]);
        }
        return $this->repositories($req);
    }

    /** Re-reads the repository description from GitHub (the one shown to members on "New change"). */
    public function syncRepositoryDescription(Request $req): Response
    {
        $this->requireAdmin();
        $id = $req->intParam('id');
        $r = $this->app->db()->one('SELECT * FROM repositories WHERE id = ?', [$id]) ?? throw HttpException::notFound();
        $info = $this->app->repos()->repository((int) $r['installation_id'], (string) $r['owner'], (string) $r['name']);
        $this->app->db()->update('repositories', ['description' => $info['description'] ?? null], 'id = ?', [$id]);
        return $this->repositories($req);
    }

    public function deleteRepository(Request $req): Response
    {
        $this->requireAdmin();
        $id = $req->intParam('id');
        $open = (int) $this->app->db()->value("SELECT COUNT(*) FROM tasks WHERE repository_id = ? AND state != 'closed'", [$id]);
        if ($open > 0) {
            $this->app->db()->update('repositories', ['enabled' => 0], 'id = ?', [$id]);
        } else {
            $this->app->db()->run('DELETE FROM repositories WHERE id = ?', [$id]);
        }
        return $this->repositories($req);
    }

    // ---- Slack --------------------------------------------------------------

    public function slackManifest(Request $req): Response
    {
        $this->requireAdmin();
        $slackProvider = $this->app->db()->one("SELECT id FROM auth_providers WHERE type = 'slack' ORDER BY id LIMIT 1");
        $manifest = ManifestBuilder::build($this->app->baseUrl(), (string) $this->app->settings()->get('site_name'), $slackProvider ? (int) $slackProvider['id'] : null);
        return Response::json(['yaml' => ManifestBuilder::toYaml($manifest), 'json' => $manifest, 'hasSlackLogin' => $slackProvider !== null]);
    }

    public function slackTest(Request $req): Response
    {
        $me = $this->requireAdmin();
        $slack = $this->app->slack() ?? throw HttpException::badRequest('Enter the Slack bot token first', 'slack_not_configured');
        $auth = $slack->authTest();
        if (empty($auth['ok'])) {
            return Response::json(['ok' => false, 'error' => $auth['error'] ?? 'auth_failed']);
        }
        if (empty($me['slack_user_id']) && !empty($me['email'])) {
            $id = $slack->lookupUserIdByEmail((string) $me['email']);
            if ($id !== null) {
                $this->app->db()->update('users', ['slack_user_id' => $id], 'id = ?', [$me['id']]);
                $me['slack_user_id'] = $id;
            }
        }
        $dm = $this->app->notifier()->test($me);
        return Response::json(['ok' => !empty($dm['ok']), 'team' => $auth['team'] ?? null, 'error' => $dm['error'] ?? null]);
    }
}
