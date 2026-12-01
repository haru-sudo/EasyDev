<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\GitHub\Webhook;
use EasyDev\Http\Request;
use EasyDev\Http\Response;

final class WebhookController extends Controller
{
    public function github(Request $req): Response
    {
        $secret = (string) $this->app->settings()->get('github_webhook_secret');
        if (!Webhook::verify($secret, $req->raw(), $req->header('x-hub-signature-256'))) {
            return Response::error('bad_signature', 'Invalid signature', 401);
        }
        $event = (string) $req->header('x-github-event');
        if ($event === 'ping') {
            return Response::json(['ok' => true]);
        }
        $payload = json_decode($req->raw(), true);
        if (!is_array($payload)) {
            return Response::error('bad_payload', 'Invalid JSON', 400);
        }
        try {
            $n = (new Webhook($this->app->statusSync()))->handle($event, $payload);
        } catch (\Throwable $e) {
            error_log('[easydev] webhook failed: ' . $e->getMessage());
            return Response::error('sync_failed', 'Sync failed', 500);
        }
        return Response::json(['ok' => true, 'synced' => $n]);
    }
}
