<?php

declare(strict_types=1);

namespace EasyDev\Auth;

use EasyDev\Auth\Providers\LoginDenied;
use EasyDev\Auth\Providers\OAuthProvider;
use EasyDev\Auth\Providers\Profile;
use EasyDev\Db\Database;
use EasyDev\Support\Clock;
use EasyDev\Support\Crypto;
use EasyDev\Support\HttpClient;
use EasyDev\Support\Settings;

final class AuthService
{
    public function __construct(
        private Database $db,
        private Crypto $crypto,
        private Settings $settings,
        private HttpClient $http,
        private Users $users,
    ) {}

    /** @return list<array<string,mixed>> */
    public function enabledProviders(): array
    {
        return $this->db->all('SELECT id, type, name FROM auth_providers WHERE enabled = 1 ORDER BY sort, id');
    }

    public function provider(int $id, bool $requireEnabled = true): OAuthProvider
    {
        $row = $this->db->one('SELECT * FROM auth_providers WHERE id = ?', [$id]);
        if ($row === null || ($requireEnabled && (int) $row['enabled'] !== 1)) {
            throw new LoginDenied('provider_disabled');
        }
        $row['client_secret'] = $this->crypto->decrypt($row['client_secret_enc'] ?? null);
        return new OAuthProvider($row, $this->http);
    }

    /**
     * Resolve (or create) the local user for a provider profile.
     * @return array<string,mixed> the user row
     */
    public function loginWithProfile(OAuthProvider $provider, Profile $p): array
    {
        $global = array_filter(array_map('trim', explode(',', (string) $this->settings->get('allowed_email_domains'))));
        if ($global !== []) {
            $domain = strtolower((string) substr((string) strrchr((string) $p->email, '@'), 1));
            if (!$p->emailVerified || !in_array($domain, array_map('strtolower', $global), true)) {
                throw new LoginDenied('wrong_domain');
            }
        }

        return $this->db->transaction(function () use ($provider, $p): array {
            $now = Clock::now();
            $identity = $this->db->one('SELECT * FROM user_identities WHERE provider_id = ? AND subject = ?', [$provider->id(), $p->subject]);
            $user = $identity ? $this->users->find((int) $identity['user_id']) : null;
            $isNew = false;

            if ($user === null && $p->email !== null && $p->emailVerified) {
                // Link to an existing account with the same verified email (e.g. the admin, or another provider).
                $user = $this->users->findByEmail($p->email);
            }
            if ($user === null) {
                $isNew = true;
                $id = $this->users->create([
                    'name' => mb_substr($p->name, 0, 190),
                    'email' => $p->email,
                    'avatar_url' => $p->avatarUrl,
                    'status' => $this->settings->get('auto_approve_users') === '1' ? Users::STATUS_ACTIVE : Users::STATUS_PENDING,
                    'locale' => (string) $this->settings->get('default_locale'),
                    'created_at' => $now,
                ]);
                $user = $this->users->find($id);
            }
            if ($identity === null) {
                $this->db->insertIgnore('user_identities', [
                    'user_id' => $user['id'],
                    'provider_id' => $provider->id(),
                    'subject' => $p->subject,
                    'email' => $p->email,
                    'created_at' => $now,
                ]);
            }
            $update = ['last_login_at' => $now];
            if (empty($user['avatar_url']) && $p->avatarUrl) {
                $update['avatar_url'] = $p->avatarUrl;
            }
            if (empty($user['email']) && $p->email && $p->emailVerified) {
                $update['email'] = $p->email;
            }
            if ($provider->type() === 'slack' && !empty($p->extra['slack_user_id'])) {
                $update['slack_user_id'] = $p->extra['slack_user_id'];
            }
            $this->db->update('users', $update, 'id = ?', [$user['id']]);
            $user = $this->users->find((int) $user['id']);
            $user['_is_new'] = $isNew;
            return $user;
        });
    }

    /** @return array<string,mixed>|null */
    public function loginWithPassword(string $email, string $password): ?array
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || empty($user['password_hash']) || !password_verify($password, (string) $user['password_hash'])) {
            // Constant-ish time: always hash once.
            password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            return null;
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        $this->db->update('users', ['last_login_at' => Clock::now()], 'id = ?', [$user['id']]);
        return $user;
    }

    /** @param array<string,mixed> $user */
    public static function startSession(array $user): void
    {
        Session::regenerate();
        Session::set('uid', (int) $user['id']);
    }
}
