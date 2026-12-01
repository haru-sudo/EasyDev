<?php

declare(strict_types=1);

namespace EasyDev\Auth;

use EasyDev\Support\Config;

/** Wrapper around PHP native sessions, stored under storage/sessions. */
final class Session
{
    private static bool $started = false;
    /** @var array<string,mixed> used in tests / CLI instead of $_SESSION */
    private static array $memory = [];
    public static bool $useMemory = false;

    public static function start(): void
    {
        if (self::$started || self::$useMemory || PHP_SAPI === 'cli') {
            self::$started = true;
            return;
        }
        $dir = Config::storageDir() . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('easydev_sid');
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
        ini_set('session.use_strict_mode', '1');
        session_start();
        self::$started = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return self::store()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        if (self::isMemory()) {
            self::$memory[$key] = $value;
        } else {
            $_SESSION[$key] = $value;
        }
    }

    public static function forget(string $key): void
    {
        self::start();
        if (self::isMemory()) {
            unset(self::$memory[$key]);
        } else {
            unset($_SESSION[$key]);
        }
    }

    public static function pull(string $key): mixed
    {
        $v = self::get($key);
        self::forget($key);
        return $v;
    }

    public static function regenerate(): void
    {
        self::start();
        if (!self::isMemory()) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        self::start();
        if (self::isMemory()) {
            self::$memory = [];
            return;
        }
        $_SESSION = [];
        session_destroy();
    }

    /** Release the session lock so long requests (SSE) do not block the user's other requests. */
    public static function close(): void
    {
        if (!self::isMemory() && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public static function csrfToken(): string
    {
        $t = self::get('csrf');
        if (!is_string($t)) {
            $t = bin2hex(random_bytes(16));
            self::set('csrf', $t);
        }
        return $t;
    }

    private static function isMemory(): bool
    {
        return self::$useMemory || PHP_SAPI === 'cli';
    }

    /** @return array<string,mixed> */
    private static function store(): array
    {
        return self::isMemory() ? self::$memory : ($_SESSION ?? []);
    }
}
