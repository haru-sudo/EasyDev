<?php

declare(strict_types=1);

namespace EasyDev\Auth;

use EasyDev\Db\Database;
use EasyDev\Support\Clock;

final class Users
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MEMBER = 'member';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PENDING = 'pending';
    public const STATUS_DISABLED = 'disabled';

    public const NOTIFY_KEYS = ['submitted', 'review_started', 'changes_requested', 'approved', 'merged', 'closed', 'ci_failed', 'commented'];
    public const ADMIN_NOTIFY_KEYS = ['admin_new_submission', 'admin_pending_user', 'admin_usage'];

    public function __construct(private Database $db) {}

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE LOWER(email) = LOWER(?) ORDER BY id LIMIT 1', [$email]);
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        return $this->db->insert('users', $data + [
            'role' => self::ROLE_MEMBER,
            'status' => self::STATUS_PENDING,
            'locale' => 'ja',
            'created_at' => Clock::now(),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function admins(): array
    {
        return $this->db->all('SELECT * FROM users WHERE role = ? AND status = ?', [self::ROLE_ADMIN, self::STATUS_ACTIVE]);
    }

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM users');
    }

    /** @param array<string,mixed> $user @return array<string,bool> */
    public static function notifyPrefs(array $user): array
    {
        $prefs = json_decode((string) ($user['notify_prefs'] ?? ''), true);
        $prefs = is_array($prefs) ? $prefs : [];
        $out = [];
        foreach ([...self::NOTIFY_KEYS, ...self::ADMIN_NOTIFY_KEYS] as $k) {
            $out[$k] = (bool) ($prefs[$k] ?? true);
        }
        return $out;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public static function toPublic(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'avatarUrl' => $user['avatar_url'],
            'role' => $user['role'],
            'status' => $user['status'],
            'locale' => $user['locale'],
            'slackLinked' => !empty($user['slack_user_id']),
            'hasPassword' => !empty($user['password_hash']),
            'notifyPrefs' => self::notifyPrefs($user),
            'dailyTokenLimit' => $user['daily_token_limit'] !== null ? (int) $user['daily_token_limit'] : null,
            'createdAt' => (int) $user['created_at'],
            'lastLoginAt' => $user['last_login_at'] !== null ? (int) $user['last_login_at'] : null,
        ];
    }
}
