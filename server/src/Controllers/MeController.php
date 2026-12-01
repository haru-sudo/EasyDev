<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\Auth\Users;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;

final class MeController extends Controller
{
    public function update(Request $req): Response
    {
        $u = $this->app->user() ?? throw HttpException::unauthorized();
        $update = [];
        if (in_array($req->input('locale'), ['ja', 'en'], true)) {
            $update['locale'] = (string) $req->input('locale');
        }
        $name = self::str($req->input('name'), 100);
        if ($name !== '') {
            $update['name'] = $name;
        }
        $prefs = $req->input('notifyPrefs');
        if (is_array($prefs)) {
            $clean = [];
            foreach ([...Users::NOTIFY_KEYS, ...Users::ADMIN_NOTIFY_KEYS] as $k) {
                if (array_key_exists($k, $prefs)) {
                    $clean[$k] = (bool) $prefs[$k];
                }
            }
            $update['notify_prefs'] = json_encode($clean + Users::notifyPrefs($u));
        }
        $newPassword = (string) $req->input('newPassword', '');
        if ($newPassword !== '') {
            if (!empty($u['password_hash']) && !password_verify((string) $req->input('currentPassword', ''), (string) $u['password_hash'])) {
                throw HttpException::badRequest('Current password is incorrect', 'invalid_credentials');
            }
            if (strlen($newPassword) < 10) {
                throw HttpException::badRequest('Password must be at least 10 characters', 'weak_password');
            }
            $update['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        if ($update !== []) {
            $this->app->db()->update('users', $update, 'id = ?', [$u['id']]);
        }
        return Response::json(['user' => Users::toPublic($this->app->users()->find((int) $u['id']))]);
    }

    public function linkSlack(Request $req): Response
    {
        $u = $this->app->user() ?? throw HttpException::unauthorized();
        $slack = $this->app->slack() ?? throw new HttpException(400, 'slack_not_configured', 'Slack notifications are not set up.');
        if (empty($u['email'])) {
            throw HttpException::badRequest('Your account has no email address', 'no_email');
        }
        $id = $slack->lookupUserIdByEmail((string) $u['email']);
        if ($id === null) {
            throw new HttpException(404, 'slack_user_not_found', 'No Slack member with your email address was found.');
        }
        $this->app->db()->update('users', ['slack_user_id' => $id], 'id = ?', [$u['id']]);
        return Response::json(['user' => Users::toPublic($this->app->users()->find((int) $u['id']))]);
    }

    public function testNotification(Request $req): Response
    {
        $u = $this->requireUser();
        $r = $this->app->notifier()->test($u);
        return Response::json(['ok' => !empty($r['ok']), 'error' => $r['error'] ?? null]);
    }
}
