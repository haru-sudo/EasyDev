<?php

declare(strict_types=1);

namespace EasyDev\Support;

use EasyDev\Db\Database;

/** Key/value settings. Keys listed in SECRET are encrypted at rest and never returned to the browser. */
final class Settings
{
    public const SECRET = [
        'anthropic_api_key',
        'github_private_key',
        'github_webhook_secret',
        'github_client_secret',
        'slack_bot_token',
        'slack_signing_secret',
    ];

    public const DEFAULTS = [
        'site_name' => 'EasyDev',
        'claude_model' => 'claude-opus-5-5',
        'claude_effort' => 'medium',
        'claude_fallbacks' => '1',
        'default_daily_token_limit' => '2000000',
        'auto_approve_users' => '0',
        'allowed_email_domains' => '',
        'default_locale' => 'en',
        'webcontainer_api_key' => '',
        // AGPL-3.0: where users can get the source code of the version they use (change it if you modify EasyDev).
        'source_url' => 'https://github.com/haru-sudo/EasyDev',
    ];

    /** @var array<string,?string>|null */
    private ?array $cache = null;

    public function __construct(private Database $db, private Crypto $crypto) {}

    public function get(string $key, ?string $default = null): ?string
    {
        $this->load();
        $v = $this->cache[$key] ?? null;
        if ($v === null) {
            return $default ?? (self::DEFAULTS[$key] ?? null);
        }
        return in_array($key, self::SECRET, true) ? $this->crypto->decrypt($v) : $v;
    }

    public function has(string $key): bool
    {
        $this->load();
        return ($this->cache[$key] ?? null) !== null;
    }

    public function set(string $key, ?string $value): void
    {
        $stored = in_array($key, self::SECRET, true) ? $this->crypto->encrypt($value) : $value;
        if ($value === null || $value === '') {
            $this->db->run('DELETE FROM settings WHERE name = ?', [$key]);
        } else {
            $this->db->run($this->db->upsertSql('settings', ['name', 'value'], ['name']), [$key, $stored]);
        }
        $this->cache = null;
    }

    /** Non-secret values plus a boolean for whether each secret is configured. @return array<string,mixed> */
    public function publicView(): array
    {
        $this->load();
        $out = self::DEFAULTS;
        foreach ($this->cache as $k => $v) {
            if (!in_array($k, self::SECRET, true)) {
                $out[$k] = $v;
            }
        }
        foreach (self::SECRET as $k) {
            $out[$k . '_set'] = ($this->cache[$k] ?? null) !== null;
        }
        return $out;
    }

    private function load(): void
    {
        if ($this->cache !== null) {
            return;
        }
        $this->cache = [];
        foreach ($this->db->all('SELECT name, value FROM settings') as $row) {
            $this->cache[(string) $row['name']] = $row['value'] === null ? null : (string) $row['value'];
        }
    }
}
