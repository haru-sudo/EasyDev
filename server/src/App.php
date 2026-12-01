<?php

declare(strict_types=1);

namespace EasyDev;

use EasyDev\Auth\AuthService;
use EasyDev\Auth\Session;
use EasyDev\Auth\Users;
use EasyDev\Claude\AnthropicGateway;
use EasyDev\Claude\ModelGateway;
use EasyDev\Claude\Usage;
use EasyDev\Db\Database;
use EasyDev\GitHub\AppClient;
use EasyDev\GitHub\PullRequests;
use EasyDev\GitHub\RepoService;
use EasyDev\GitHub\StatusSync;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Slack\Notifier;
use EasyDev\Slack\SlackClient;
use EasyDev\Support\Config;
use EasyDev\Support\Crypto;
use EasyDev\Support\HttpClient;
use EasyDev\Support\Settings;

/** Service container. Everything is created lazily so a request only builds what it uses. */
class App
{
    private ?Database $db = null;
    private ?Crypto $crypto = null;
    private ?Settings $settings = null;
    private ?HttpClient $http = null;
    private ?AppClient $github = null;
    private ?ModelGateway $gateway = null;
    /** @var array<string,mixed>|null|false */
    private array|null|false $currentUser = false;

    public function __construct(public readonly Config $config) {}

    public function installed(): bool
    {
        return $this->config->isInstalled();
    }

    public function db(): Database
    {
        if ($this->db === null) {
            $this->db = Database::connect((array) $this->config->get('db', []));
            $this->ensureSchema($this->db);
        }
        return $this->db;
    }

    /** Applies new migrations after an update (cheap marker-file check on every request). */
    private function ensureSchema(Database $db): void
    {
        $versions = array_keys(\EasyDev\Db\Schema::migrations());
        $latest = (string) end($versions);
        $marker = Config::storageDir() . '/schema-version';
        if (is_file($marker) && trim((string) file_get_contents($marker)) === $latest) {
            return;
        }
        (new \EasyDev\Db\Migrator($db))->migrate();
        @file_put_contents($marker, $latest);
    }

    public function setDb(Database $db): void
    {
        $this->db = $db;
    }

    public function crypto(): Crypto
    {
        return $this->crypto ??= new Crypto((string) $this->config->get('app_secret'));
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->db(), $this->crypto());
    }

    public function http(): HttpClient
    {
        return $this->http ??= new HttpClient();
    }

    public function setHttp(HttpClient $http): void
    {
        $this->http = $http;
    }

    public function users(): Users
    {
        return new Users($this->db());
    }

    public function auth(): AuthService
    {
        return new AuthService($this->db(), $this->crypto(), $this->settings(), $this->http(), $this->users());
    }

    public function github(): AppClient
    {
        return $this->github ??= new AppClient($this->settings(), $this->http());
    }

    public function setGithub(AppClient $gh): void
    {
        $this->github = $gh;
    }

    public function repos(): RepoService
    {
        return new RepoService($this->github(), $this->http());
    }

    public function pullRequests(): PullRequests
    {
        return new PullRequests($this->github());
    }

    public function statusSync(): StatusSync
    {
        return new StatusSync($this->db(), $this->pullRequests(), $this->notifier(), $this->settings()->get('github_bot_login'));
    }

    public function slack(): ?SlackClient
    {
        $token = $this->settings()->get('slack_bot_token');
        return $token ? new SlackClient($this->http(), $token) : null;
    }

    public function notifier(): Notifier
    {
        return new Notifier($this->db(), $this->users(), $this->slack(), $this->baseUrl());
    }

    public function gateway(): ModelGateway
    {
        if ($this->gateway === null) {
            $key = $this->settings()->get('anthropic_api_key');
            if (!$key) {
                throw new HttpException(503, 'claude_not_configured', 'The administrator has not set a Claude API key yet.');
            }
            $this->gateway = new AnthropicGateway($key);
        }
        return $this->gateway;
    }

    public function setGateway(ModelGateway $g): void
    {
        $this->gateway = $g;
    }

    public function usage(): Usage
    {
        return new Usage($this->db(), $this->settings());
    }

    /** Absolute base URL, e.g. https://example.com/easydev (no trailing slash). */
    public function baseUrl(): string
    {
        $configured = (string) $this->config->get('base_url', '');
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
        $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return ($https ? 'https' : 'http') . '://' . $host . Request::basePath();
    }

    /** @return array<string,mixed>|null */
    public function user(): ?array
    {
        if ($this->currentUser === false) {
            $uid = Session::get('uid');
            $this->currentUser = is_int($uid) ? $this->users()->find($uid) : null;
            if ($this->currentUser !== null && $this->currentUser['status'] === Users::STATUS_DISABLED) {
                $this->currentUser = null;
            }
        }
        return $this->currentUser;
    }

    public function forgetUser(): void
    {
        $this->currentUser = false;
    }
}
