<?php

declare(strict_types=1);

namespace EasyDev\Tests\Support;

use EasyDev\Db\Database;
use EasyDev\Db\Migrator;
use EasyDev\Support\Crypto;
use EasyDev\Support\Settings;

final class TestDb
{
    public static function create(): Database
    {
        $db = Database::connect(['driver' => 'sqlite', 'path' => ':memory:']);
        (new Migrator($db))->migrate();
        return $db;
    }

    public static function settings(Database $db): Settings
    {
        return new Settings($db, new Crypto(base64_encode(str_repeat('k', 32))));
    }

    /** @param array<string,mixed> $over */
    public static function user(Database $db, array $over = []): int
    {
        return $db->insert('users', $over + ['name' => 'Member', 'email' => 'm@example.com', 'role' => 'member', 'status' => 'active', 'locale' => 'ja', 'created_at' => time()]);
    }
}
