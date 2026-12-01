<?php

declare(strict_types=1);

namespace EasyDev\Tests\Unit;

use EasyDev\Auth\AuthService;
use EasyDev\Auth\Providers\LoginDenied;
use EasyDev\Auth\Providers\OAuthProvider;
use EasyDev\Auth\Users;
use EasyDev\Support\Crypto;
use EasyDev\Tests\Support\FakeHttp;
use EasyDev\Tests\Support\TestDb;
use PHPUnit\Framework\TestCase;

final class OAuthProviderTest extends TestCase
{
    private static function jwt(array $claims): string
    {
        $b = static fn ($x) => rtrim(strtr(base64_encode((string) json_encode($x)), '+/', '-_'), '=');
        return $b(['alg' => 'RS256']) . '.' . $b($claims) . '.sig';
    }

    private function slack(FakeHttp $http, array $config = []): OAuthProvider
    {
        return new OAuthProvider(['id' => 7, 'type' => 'slack', 'client_id' => 'cid', 'client_secret' => 'sec', 'config' => json_encode($config)], $http);
    }

    public function testBeginBuildsPkceUrlWithTeam(): void
    {
        $p = $this->slack(new FakeHttp(), ['team_id' => 'T123']);
        $r = $p->begin('https://x.test/auth/7/callback');
        $this->assertStringStartsWith('https://slack.com/openid/connect/authorize?', $r['url']);
        parse_str((string) parse_url($r['url'], PHP_URL_QUERY), $q);
        $this->assertSame('T123', $q['team']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame($r['state']['nonce'], $q['nonce']);
        $this->assertSame('openid profile email', $q['scope']);
    }

    public function testCompleteValidatesTokenAndWorkspace(): void
    {
        $http = new FakeHttp();
        $p = $this->slack($http, ['team_id' => 'T123']);
        $begin = $p->begin('https://x.test/cb');
        $claims = ['iss' => 'https://slack.com', 'aud' => 'cid', 'sub' => 'U1', 'exp' => time() + 60, 'nonce' => $begin['state']['nonce'], 'email' => 'a@x.jp', 'email_verified' => true, 'name' => 'A', 'https://slack.com/team_id' => 'T999', 'https://slack.com/user_id' => 'U1'];
        $http->on('POST', 'https://slack.com/api/openid.connect.token', 200, ['ok' => true, 'access_token' => 'at', 'id_token' => self::jwt($claims)]);
        $http->on('GET', 'https://slack.com/api/openid.connect.userInfo', 200, ['ok' => true, 'sub' => 'U1']);
        try {
            $p->complete('code', $begin['state']['state'], $begin['state']);
            $this->fail('expected wrong workspace');
        } catch (LoginDenied $e) {
            $this->assertSame('wrong_workspace', $e->reason);
        }
        $claims['https://slack.com/team_id'] = 'T123';
        $http->routes[0][3] = ['ok' => true, 'access_token' => 'at', 'id_token' => self::jwt($claims)];
        $profile = $p->complete('code', $begin['state']['state'], $begin['state']);
        $this->assertSame('U1', $profile->subject);
        $this->assertSame('U1', $profile->extra['slack_user_id']);
        $this->assertTrue($profile->emailVerified);
    }

    public function testStateAndNonceMismatchRejected(): void
    {
        $http = new FakeHttp();
        $p = $this->slack($http);
        $begin = $p->begin('https://x.test/cb');
        $this->expectException(LoginDenied::class);
        $p->complete('code', 'wrong', $begin['state']);
    }

    public function testIdTokenChecks(): void
    {
        $p = $this->slack(new FakeHttp());
        $ok = ['iss' => 'https://slack.com', 'aud' => 'cid', 'sub' => 'U', 'exp' => time() + 60, 'nonce' => 'n'];
        $this->assertSame('U', $p->validateIdToken(self::jwt($ok), 'n', 'https://slack.com')['sub']);
        foreach ([['aud' => 'other'], ['exp' => time() - 1000], ['nonce' => 'x'], ['iss' => 'https://evil']] as $bad) {
            try {
                $p->validateIdToken(self::jwt($bad + $ok), 'n', 'https://slack.com');
                $this->fail('accepted bad token ' . json_encode($bad));
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testLoginCreatesPendingUserAndLinksByVerifiedEmail(): void
    {
        $db = TestDb::create();
        $settings = TestDb::settings($db);
        $crypto = new Crypto(base64_encode(str_repeat('k', 32)));
        $auth = new AuthService($db, $crypto, $settings, new FakeHttp(), new Users($db));
        $adminId = TestDb::user($db, ['email' => 'admin@x.jp', 'role' => 'admin']);
        $p = $this->slack(new FakeHttp());

        $u = $auth->loginWithProfile($p, $p->profileFromClaims(['sub' => 'U9', 'email' => 'new@x.jp', 'email_verified' => true, 'name' => 'New', 'https://slack.com/user_id' => 'U9']));
        $this->assertTrue($u['_is_new']);
        $this->assertSame('pending', $u['status']);
        $this->assertSame('U9', $u['slack_user_id']);

        $again = $auth->loginWithProfile($p, $p->profileFromClaims(['sub' => 'U9', 'email' => 'new@x.jp', 'email_verified' => true, 'name' => 'New']));
        $this->assertSame($u['id'], $again['id']);
        $this->assertFalse($again['_is_new']);

        $linked = $auth->loginWithProfile($p, $p->profileFromClaims(['sub' => 'U1', 'email' => 'ADMIN@x.jp', 'email_verified' => true, 'name' => 'Admin']));
        $this->assertSame($adminId, (int) $linked['id']);

        // Unverified email must not take over an account.
        $other = $auth->loginWithProfile($p, $p->profileFromClaims(['sub' => 'U2', 'email' => 'admin@x.jp', 'email_verified' => false, 'name' => 'Mallory']));
        $this->assertNotSame($adminId, (int) $other['id']);
    }

    public function testGlobalDomainRestriction(): void
    {
        $db = TestDb::create();
        $settings = TestDb::settings($db);
        $settings->set('allowed_email_domains', 'example.com');
        $auth = new AuthService($db, new Crypto(base64_encode(str_repeat('k', 32))), $settings, new FakeHttp(), new Users($db));
        $p = $this->slack(new FakeHttp());
        $this->expectException(LoginDenied::class);
        $auth->loginWithProfile($p, $p->profileFromClaims(['sub' => 'U3', 'email' => 'x@gmail.com', 'email_verified' => true, 'name' => 'X']));
    }
}
