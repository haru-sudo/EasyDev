<?php

declare(strict_types=1);

namespace EasyDev\Auth\Providers;

use EasyDev\Support\Clock;
use EasyDev\Support\HttpClient;

/**
 * Authorization-code login (with PKCE) for OIDC and plain OAuth2 providers.
 *
 * ID tokens are received directly from the token endpoint over TLS, so per
 * OpenID Connect Core 3.1.3.7 we validate their claims (iss/aud/exp/nonce)
 * rather than the signature.
 */
final class OAuthProvider
{
    /** @var array<string,mixed> */
    private array $def;

    /**
     * @param array<string,mixed> $row auth_providers row (client_secret already decrypted into 'client_secret')
     */
    public function __construct(private array $row, private HttpClient $http)
    {
        $preset = Presets::get((string) $row['type']);
        if ($preset === null) {
            throw new \InvalidArgumentException('Unknown provider type ' . $row['type']);
        }
        $config = $this->config();
        $this->def = array_merge($preset, array_filter([
            'discovery_url' => $config['discovery_url'] ?? null,
            'scopes' => $config['scopes'] ?? null,
        ]));
        if ($row['type'] === 'microsoft') {
            $tenant = trim((string) ($config['tenant'] ?? '')) ?: 'common';
            $this->def['discovery_url'] = str_replace('{tenant}', rawurlencode($tenant), (string) $this->def['discovery_url']);
            $this->def['tenant'] = $tenant;
        }
    }

    public function id(): int
    {
        return (int) $this->row['id'];
    }

    public function type(): string
    {
        return (string) $this->row['type'];
    }

    /** @return array<string,mixed> */
    public function config(): array
    {
        $c = json_decode((string) ($this->row['config'] ?? ''), true);
        return is_array($c) ? $c : [];
    }

    /**
     * Build the redirect URL to the provider and the state to keep in the session.
     * @return array{url:string, state:array<string,string>}
     */
    public function begin(string $redirectUri): array
    {
        $ep = $this->endpoints();
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = [
            'response_type' => 'code',
            'client_id' => (string) $this->row['client_id'],
            'redirect_uri' => $redirectUri,
            'scope' => $this->scopes(),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
        if ($this->def['kind'] === 'oidc') {
            $params['nonce'] = $nonce;
        }
        $config = $this->config();
        if ($this->type() === 'slack' && !empty($config['team_id'])) {
            $params['team'] = (string) $config['team_id'];
        }
        if ($this->type() === 'google' && !empty($config['hosted_domain'])) {
            $params['hd'] = (string) $config['hosted_domain'];
        }
        if ($this->type() === 'discord') {
            $params['prompt'] = 'none';
        }
        $sep = str_contains($ep['authorize'], '?') ? '&' : '?';
        return [
            'url' => $ep['authorize'] . $sep . http_build_query($params),
            'state' => ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'provider' => (string) $this->id(), 'redirect_uri' => $redirectUri],
        ];
    }

    /** @param array<string,string> $saved state saved by begin() */
    public function complete(string $code, string $returnedState, array $saved): Profile
    {
        if ($returnedState === '' || !hash_equals((string) ($saved['state'] ?? ''), $returnedState)) {
            throw new LoginDenied('state_mismatch', 'Login session expired. Please try again.');
        }
        $ep = $this->endpoints();
        $resp = $this->http->request('POST', $ep['token'], ['Accept' => 'application/json'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string) $saved['redirect_uri'],
            'client_id' => (string) $this->row['client_id'],
            'client_secret' => (string) ($this->row['client_secret'] ?? ''),
            'code_verifier' => (string) $saved['verifier'],
        ], form: true);
        $tok = is_array($resp['json']) ? $resp['json'] : [];
        if ($resp['status'] >= 400 || empty($tok['access_token']) || (isset($tok['ok']) && $tok['ok'] === false)) {
            $err = (string) ($tok['error_description'] ?? $tok['error'] ?? ('HTTP ' . $resp['status']));
            throw new \RuntimeException('Token exchange failed: ' . $err);
        }
        $accessToken = (string) $tok['access_token'];
        $claims = [];
        if ($this->def['kind'] === 'oidc') {
            if (empty($tok['id_token'])) {
                throw new \RuntimeException('Provider did not return an id_token');
            }
            $claims = $this->validateIdToken((string) $tok['id_token'], (string) $saved['nonce'], $ep['issuer']);
            if (!empty($ep['userinfo'])) {
                $ui = $this->http->request('GET', $ep['userinfo'], ['Authorization' => 'Bearer ' . $accessToken]);
                if ($ui['status'] < 400 && is_array($ui['json']) && (($ui['json']['sub'] ?? $claims['sub']) === $claims['sub'])) {
                    $claims = array_merge($ui['json'], $claims);
                }
            }
        } else {
            $ui = $this->http->request('GET', (string) $this->def['userinfo_url'], ['Authorization' => 'Bearer ' . $accessToken]);
            if ($ui['status'] >= 400 || !is_array($ui['json'])) {
                throw new \RuntimeException('Failed to read user profile');
            }
            $claims = $ui['json'];
        }
        $profile = $this->profileFromClaims($claims, $accessToken);
        $this->enforceRestrictions($profile, $accessToken);
        return $profile;
    }

    /** @return array<string,mixed> */
    public function validateIdToken(string $jwt, string $nonce, ?string $issuer): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \RuntimeException('Malformed id_token');
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (!is_array($payload) || empty($payload['sub'])) {
            throw new \RuntimeException('Malformed id_token payload');
        }
        $aud = (array) ($payload['aud'] ?? []);
        if (!in_array((string) $this->row['client_id'], $aud, true)) {
            throw new \RuntimeException('id_token audience mismatch');
        }
        if ((int) ($payload['exp'] ?? 0) < Clock::now() - 300) {
            throw new \RuntimeException('id_token expired');
        }
        if (!hash_equals($nonce, (string) ($payload['nonce'] ?? ''))) {
            throw new \RuntimeException('id_token nonce mismatch');
        }
        // Multi-tenant Microsoft endpoints issue per-tenant issuers; validate the tenant restriction instead.
        if ($issuer !== null && $issuer !== '' && !str_contains($issuer, '{tenantid}') && rtrim((string) ($payload['iss'] ?? ''), '/') !== rtrim($issuer, '/')) {
            throw new \RuntimeException('id_token issuer mismatch');
        }
        return $payload;
    }

    /** @param array<string,mixed> $c */
    public function profileFromClaims(array $c, string $accessToken = ''): Profile
    {
        switch ($this->type()) {
            case 'slack':
                return new Profile(
                    (string) $c['sub'],
                    isset($c['email']) ? (string) $c['email'] : null,
                    (bool) ($c['email_verified'] ?? false),
                    (string) ($c['name'] ?? $c['given_name'] ?? 'Slack user'),
                    isset($c['picture']) ? (string) $c['picture'] : null,
                    [
                        'team_id' => (string) ($c['https://slack.com/team_id'] ?? ''),
                        'slack_user_id' => (string) ($c['https://slack.com/user_id'] ?? ''),
                    ],
                );
            case 'discord':
                $avatar = !empty($c['avatar']) ? sprintf('https://cdn.discordapp.com/avatars/%s/%s.png', $c['id'], $c['avatar']) : null;
                return new Profile((string) $c['id'], isset($c['email']) ? (string) $c['email'] : null, (bool) ($c['verified'] ?? false), (string) ($c['global_name'] ?? $c['username'] ?? 'Discord user'), $avatar);
            case 'github':
                [$email, $verified] = $this->githubPrimaryEmail($accessToken, $c);
                return new Profile((string) $c['id'], $email, $verified, (string) ($c['name'] ?? $c['login'] ?? 'GitHub user'), isset($c['avatar_url']) ? (string) $c['avatar_url'] : null, ['login' => (string) ($c['login'] ?? '')]);
            case 'microsoft':
                $email = $c['email'] ?? $c['preferred_username'] ?? null;
                // Entra ID does not assert email_verified; treat it as verified only for a fixed tenant.
                $fixedTenant = !in_array($this->def['tenant'] ?? 'common', ['common', 'organizations', 'consumers'], true);
                return new Profile((string) ($c['oid'] ?? $c['sub']), $email !== null ? (string) $email : null, $fixedTenant, (string) ($c['name'] ?? 'Microsoft user'), null, ['tid' => (string) ($c['tid'] ?? '')]);
            default:
                return new Profile(
                    (string) $c['sub'],
                    isset($c['email']) ? (string) $c['email'] : null,
                    filter_var($c['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
                    (string) ($c['name'] ?? $c['preferred_username'] ?? $c['email'] ?? 'User'),
                    isset($c['picture']) ? (string) $c['picture'] : null,
                    ['hd' => (string) ($c['hd'] ?? '')],
                );
        }
    }

    public function enforceRestrictions(Profile $p, string $accessToken): void
    {
        $cfg = $this->config();
        $type = $this->type();
        if ($type === 'slack' && !empty($cfg['team_id']) && $p->extra['team_id'] !== $cfg['team_id']) {
            throw new LoginDenied('wrong_workspace');
        }
        if ($type === 'google' && !empty($cfg['hosted_domain']) && strcasecmp((string) ($p->extra['hd'] ?? ''), (string) $cfg['hosted_domain']) !== 0) {
            throw new LoginDenied('wrong_domain');
        }
        if ($type === 'microsoft' && !in_array($this->def['tenant'] ?? 'common', ['common', 'organizations', 'consumers'], true)
            && strcasecmp((string) ($p->extra['tid'] ?? ''), (string) $this->def['tenant']) !== 0
            && !$this->tenantIsDomain()) {
            throw new LoginDenied('wrong_tenant');
        }
        if ($type === 'discord' && !empty($cfg['guild_id'])) {
            $r = $this->http->request('GET', 'https://discord.com/api/users/@me/guilds', ['Authorization' => 'Bearer ' . $accessToken]);
            $ids = is_array($r['json']) ? array_column($r['json'], 'id') : [];
            if (!in_array((string) $cfg['guild_id'], array_map('strval', $ids), true)) {
                throw new LoginDenied('not_in_guild');
            }
        }
        if ($type === 'github' && !empty($cfg['org'])) {
            $r = $this->http->request('GET', 'https://api.github.com/user/memberships/orgs/' . rawurlencode((string) $cfg['org']), ['Authorization' => 'Bearer ' . $accessToken]);
            if ($r['status'] !== 200 || (($r['json']['state'] ?? '') !== 'active')) {
                throw new LoginDenied('not_in_org');
            }
        }
        $domains = array_filter(array_map('trim', explode(',', (string) ($cfg['allowed_email_domains'] ?? ''))));
        if ($domains !== []) {
            $domain = strtolower((string) substr((string) strrchr((string) $p->email, '@'), 1));
            if (!$p->emailVerified || !in_array($domain, array_map('strtolower', $domains), true)) {
                throw new LoginDenied('wrong_domain');
            }
        }
    }

    public function scopes(): string
    {
        $scopes = (string) $this->def['scopes'];
        $cfg = $this->config();
        if ($this->type() === 'discord' && !empty($cfg['guild_id']) && !str_contains($scopes, 'guilds')) {
            $scopes .= ' guilds';
        }
        if ($this->type() === 'github' && !empty($cfg['org']) && !str_contains($scopes, 'read:org')) {
            $scopes .= ' read:org';
        }
        return $scopes;
    }

    /** @return array{authorize:string, token:string, userinfo:?string, issuer:?string} */
    public function endpoints(): array
    {
        if (!empty($this->def['discovery_url'])) {
            $doc = $this->discover((string) $this->def['discovery_url']);
            return [
                'authorize' => (string) $doc['authorization_endpoint'],
                'token' => (string) $doc['token_endpoint'],
                'userinfo' => isset($doc['userinfo_endpoint']) ? (string) $doc['userinfo_endpoint'] : null,
                'issuer' => isset($doc['issuer']) ? (string) $doc['issuer'] : null,
            ];
        }
        return [
            'authorize' => (string) $this->def['authorize_url'],
            'token' => (string) $this->def['token_url'],
            'userinfo' => isset($this->def['userinfo_url']) ? (string) $this->def['userinfo_url'] : null,
            'issuer' => isset($this->def['issuer']) ? (string) $this->def['issuer'] : null,
        ];
    }

    /** @return array<string,mixed> */
    private function discover(string $url): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new \RuntimeException('Discovery URL must use https');
        }
        $resp = $this->http->request('GET', $url);
        if ($resp['status'] !== 200 || !is_array($resp['json']) || empty($resp['json']['authorization_endpoint'])) {
            throw new \RuntimeException('OpenID discovery failed for ' . $url);
        }
        return $resp['json'];
    }

    private function tenantIsDomain(): bool
    {
        return str_contains((string) ($this->def['tenant'] ?? ''), '.');
    }

    /** @param array<string,mixed> $user @return array{?string,bool} */
    private function githubPrimaryEmail(string $accessToken, array $user): array
    {
        if ($accessToken !== '') {
            $r = $this->http->request('GET', 'https://api.github.com/user/emails', ['Authorization' => 'Bearer ' . $accessToken]);
            if (is_array($r['json'])) {
                foreach ($r['json'] as $e) {
                    if (is_array($e) && !empty($e['primary'])) {
                        return [(string) $e['email'], (bool) ($e['verified'] ?? false)];
                    }
                }
            }
        }
        return [isset($user['email']) ? (string) $user['email'] : null, false];
    }
}
