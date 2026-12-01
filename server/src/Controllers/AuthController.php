<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Auth\AuthService;
use EasyDev\Auth\Providers\LoginDenied;
use EasyDev\Auth\Session;
use EasyDev\Auth\Users;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;

final class AuthController extends Controller
{
    public function passwordLogin(Request $req): Response
    {
        $email = self::str($req->input('email'), 190);
        $password = (string) $req->input('password', '');
        $key = 'login_fail_' . md5(strtolower($email));
        $fails = (array) Session::get($key, []);
        $fails = array_filter($fails, static fn ($t) => $t > time() - 600);
        if (count($fails) >= 8) {
            throw new HttpException(429, 'too_many_attempts', 'Too many attempts. Please wait a few minutes.');
        }
        $user = $this->app->auth()->loginWithPassword($email, $password);
        if ($user === null || $user['status'] === Users::STATUS_DISABLED) {
            $fails[] = time();
            Session::set($key, $fails);
            throw new HttpException(401, 'invalid_credentials', 'Email or password is incorrect.');
        }
        Session::forget($key);
        AuthService::startSession($user);
        return Response::json(['ok' => true]);
    }

    public function logout(Request $req): Response
    {
        Session::destroy();
        return Response::json(['ok' => true]);
    }

    public function start(Request $req): Response
    {
        $provider = $this->app->auth()->provider($req->intParam('id'));
        $begin = $provider->begin($this->callbackUrl($provider->id()));
        Session::set('oauth', $begin['state']);
        return Response::redirect($begin['url']);
    }

    public function callback(Request $req): Response
    {
        $saved = (array) Session::pull('oauth');
        $base = $this->app->baseUrl();
        try {
            if ($req->query('error') !== null) {
                throw new LoginDenied('cancelled');
            }
            if ((string) ($saved['provider'] ?? '') !== (string) $req->intParam('id')) {
                throw new LoginDenied('state_mismatch');
            }
            $provider = $this->app->auth()->provider($req->intParam('id'));
            $profile = $provider->complete((string) $req->query('code', ''), (string) $req->query('state', ''), $saved);
            $user = $this->app->auth()->loginWithProfile($provider, $profile);
            if ($user['status'] === Users::STATUS_DISABLED) {
                throw new LoginDenied('disabled');
            }
            AuthService::startSession($user);
            if (!empty($user['_is_new']) && $user['status'] === Users::STATUS_PENDING) {
                $this->app->notifier()->userPending($user);
            }
            $this->autoLinkSlack($user);
            return Response::redirect($base . '/');
        } catch (LoginDenied $e) {
            Session::set('login_error', $e->reason);
        } catch (\Throwable $e) {
            error_log('[easydev] login failed: ' . $e->getMessage());
            Session::set('login_error', 'failed');
        }
        return Response::redirect($base . '/login');
    }

    public function callbackUrl(int $providerId): string
    {
        return $this->app->baseUrl() . '/auth/' . $providerId . '/callback';
    }

    /** Non-Slack logins: find the member's Slack account by email so DMs work. @param array<string,mixed> $user */
    private function autoLinkSlack(array $user): void
    {
        if (!empty($user['slack_user_id']) || empty($user['email'])) {
            return;
        }
        try {
            $slack = $this->app->slack();
            $id = $slack?->lookupUserIdByEmail((string) $user['email']);
            if ($id !== null) {
                $this->app->db()->update('users', ['slack_user_id' => $id], 'id = ?', [$user['id']]);
            }
        } catch (\Throwable $e) {
            error_log('[easydev] Slack lookup failed: ' . $e->getMessage());
        }
    }
}
