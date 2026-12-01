<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Auth\AuthService;
use EasyDev\Auth\Session;
use EasyDev\Auth\Users;
use EasyDev\Db\Database;
use EasyDev\Db\Migrator;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;
use EasyDev\Support\Clock;
use EasyDev\Support\Config;
use EasyDev\Support\Crypto;

final class SystemController extends Controller
{
    public function bootstrap(Request $req): Response
    {
        if (!$this->app->installed()) {
            return Response::json([
                'installed' => false,
                'csrf' => Session::csrfToken(),
                'sourceUrl' => \EasyDev\Support\Settings::DEFAULTS['source_url'],
                'requirements' => self::requirements(),
                'defaultSqlitePath' => Config::storageDir() . '/easydev.sqlite',
            ]);
        }
        $user = $this->app->user();
        $settings = $this->app->settings();
        return Response::json([
            'installed' => true,
            'csrf' => Session::csrfToken(),
            'siteName' => $settings->get('site_name'),
            'sourceUrl' => $settings->get('source_url') ?: \EasyDev\Support\Settings::DEFAULTS['source_url'],
            'defaultLocale' => $settings->get('default_locale'),
            'user' => $user ? Users::toPublic($user) : null,
            'providers' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'type' => $p['type'], 'name' => $p['name']], $this->app->auth()->enabledProviders()),
            'features' => [
                'claude' => $settings->has('anthropic_api_key'),
                'github' => $this->app->github()->isConfigured(),
                'slack' => $settings->has('slack_bot_token'),
            ],
            'loginError' => Session::pull('login_error'),
            'webcontainerApiKey' => $user ? ($settings->get('webcontainer_api_key') ?: null) : null,
        ]);
    }

    /** @return array<string,bool> */
    public static function requirements(): array
    {
        $storage = Config::storageDir();
        return [
            'php' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'curl' => extension_loaded('curl'),
            'openssl' => extension_loaded('openssl'),
            'sodium' => extension_loaded('sodium'),
            'mbstring' => extension_loaded('mbstring'),
            'pdo_sqlite' => extension_loaded('pdo_sqlite'),
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'storage_writable' => (is_dir($storage) && is_writable($storage)) || (!is_dir($storage) && is_writable(dirname($storage))),
        ];
    }

    public function install(Request $req): Response
    {
        if ($this->app->installed()) {
            throw HttpException::forbidden('Already installed');
        }
        $name = self::str($req->input('adminName'), 100);
        $email = self::str($req->input('adminEmail'), 190);
        $password = (string) $req->input('adminPassword', '');
        $locale = in_array($req->input('locale'), ['ja', 'en'], true) ? (string) $req->input('locale') : 'ja';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            throw HttpException::badRequest('Name, a valid email and a password of at least 10 characters are required.', 'invalid_admin');
        }
        $dbIn = (array) $req->input('db', []);
        $driver = ($dbIn['driver'] ?? 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';
        $dbCfg = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'path' => self::str($dbIn['path'] ?? '', 500) ?: Config::storageDir() . '/easydev.sqlite']
            : [
                'driver' => 'mysql',
                'host' => self::str($dbIn['host'] ?? 'localhost', 200),
                'port' => (int) ($dbIn['port'] ?? 3306),
                'database' => self::str($dbIn['database'] ?? '', 200),
                'user' => self::str($dbIn['user'] ?? '', 200),
                'password' => (string) ($dbIn['password'] ?? ''),
            ];
        if (!is_dir(Config::storageDir()) && !@mkdir(Config::storageDir(), 0700, true)) {
            throw new HttpException(500, 'storage_not_writable', 'The storage directory cannot be created: ' . Config::storageDir());
        }
        try {
            $db = Database::connect($dbCfg);
            (new Migrator($db))->migrate();
        } catch (\Throwable $e) {
            throw HttpException::badRequest('Database connection failed: ' . $e->getMessage(), 'db_failed');
        }
        if ((int) $db->value('SELECT COUNT(*) FROM users') > 0) {
            throw HttpException::forbidden('This database already contains users.');
        }
        $secret = Crypto::generateSecret();
        $config = [
            'app_secret' => $secret,
            'db' => $dbCfg,
            'base_url' => rtrim(self::str($req->input('baseUrl'), 500), '/'),
            'installed_at' => date(DATE_ATOM),
        ];
        $id = $db->insert('users', [
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => Users::ROLE_ADMIN,
            'status' => Users::STATUS_ACTIVE,
            'locale' => $locale,
            'created_at' => Clock::now(),
        ]);
        $db->run($db->upsertSql('settings', ['name', 'value'], ['name']), ['default_locale', $locale]);
        $siteName = self::str($req->input('siteName'), 60);
        if ($siteName !== '') {
            $db->run($db->upsertSql('settings', ['name', 'value'], ['name']), ['site_name', $siteName]);
        }
        Config::write($config);
        AuthService::startSession(['id' => $id]);
        return Response::json(['ok' => true]);
    }
}
