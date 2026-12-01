<?php

declare(strict_types=1);

namespace EasyDev\Slack;

use EasyDev\Auth\Users;
use EasyDev\Db\Database;
use EasyDev\GitHub\StatusMapper;
use EasyDev\Support\Clock;
use EasyDev\Support\Lang;

/** Sends Slack DMs about task status changes. Every notification is de-duplicated. */
class Notifier
{
    public function __construct(
        private Database $db,
        private Users $users,
        private ?SlackClient $slack,
        private string $baseUrl,
    ) {}

    public function enabled(): bool
    {
        return $this->slack !== null;
    }

    /** @param array<string,mixed> $task */
    public function taskStatusChanged(array $task, string $status, ?string $reviewBody = null): void
    {
        $key = match ($status) {
            StatusMapper::WAITING => null, // covered by the "submitted" notification
            StatusMapper::IN_REVIEW => 'review_started',
            StatusMapper::CHANGES_REQUESTED => 'changes_requested',
            StatusMapper::APPROVED => 'approved',
            StatusMapper::MERGED => 'merged',
            StatusMapper::CLOSED => 'closed',
            default => null,
        };
        if ($key === null) {
            return;
        }
        $user = $this->users->find((int) $task['user_id']);
        if ($user === null) {
            return;
        }
        $loc = (string) $user['locale'];
        $text = Lang::t($loc, 'notify.status', ['title' => (string) $task['title'], 'status' => Lang::t($loc, 'status.' . $status)]);
        $dedupe = sprintf('task:%d:%s:%s:%s', $task['id'], $status, $task['head_sha'] ?? '', md5((string) $reviewBody));
        $this->send($user, $key, $dedupe, $text, $task, $reviewBody);
    }

    /** @param array<string,mixed> $task */
    public function taskChecksFailed(array $task): void
    {
        $user = $this->users->find((int) $task['user_id']);
        if ($user === null) {
            return;
        }
        $text = Lang::t((string) $user['locale'], 'notify.ci_failed', ['title' => (string) $task['title']]);
        $this->send($user, 'ci_failed', sprintf('task:%d:ci_failed:%s', $task['id'], $task['head_sha'] ?? ''), $text, $task);
    }

    /** @param array<string,mixed> $task @param array<string,mixed>|null $actor who submitted (owner, admin, or the AI) */
    public function taskSubmitted(array $task, int $commitCount, ?array $actor = null): void
    {
        $user = $this->users->find((int) $task['user_id']);
        if ($user === null) {
            return;
        }
        $byAdmin = $actor !== null && isset($actor['id']) && (int) $actor['id'] !== (int) $user['id'] && ($actor['role'] ?? '') === Users::ROLE_ADMIN;
        $key = $byAdmin ? 'notify.admin_updated' : (($task['mode'] ?? 'chat') === 'auto' && $commitCount === 1 ? 'notify.auto_done' : 'notify.submitted');
        $text = Lang::t((string) $user['locale'], $key, ['title' => (string) $task['title'], 'admin' => (string) ($actor['name'] ?? '')]);
        $this->send($user, 'submitted', sprintf('task:%d:submitted:%d', $task['id'], $commitCount), $text, $task);
        foreach ($this->users->admins() as $admin) {
            if ((int) $admin['id'] === (int) $user['id'] || ($byAdmin && (int) $admin['id'] === (int) $actor['id'])) {
                continue;
            }
            $t = Lang::t((string) $admin['locale'], 'notify.admin_submission', ['user' => (string) $user['name'], 'title' => (string) $task['title']]);
            $this->send($admin, 'admin_new_submission', sprintf('admin:%d:submission:%d:%d', $admin['id'], $task['id'], $commitCount), $t, $task);
        }
    }

    /** Result of an unattended AI run (no changes, or failure). Failures also go to admins. @param array<string,mixed> $task */
    public function autoFinished(array $task, string $text, bool $failed = false): void
    {
        $user = $this->users->find((int) $task['user_id']);
        if ($user !== null) {
            $this->send($user, 'submitted', sprintf('task:%d:auto:%s:%s', $task['id'], $failed ? 'failed' : 'nochange', md5($text)), $text, $task);
        }
        if ($failed) {
            foreach ($this->users->admins() as $admin) {
                $this->send($admin, 'admin_new_submission', sprintf('admin:%d:auto_failed:%d:%s', $admin['id'], $task['id'], md5($text)), $text, $task);
            }
        }
    }

    /** @param array<string,mixed> $request app_requests row */
    public function appRequestCreated(array $request, array $requester): void
    {
        foreach ($this->users->admins() as $admin) {
            $t = Lang::t((string) $admin['locale'], 'notify.admin_app_request', ['user' => (string) $requester['name'], 'title' => (string) $request['title']]);
            $this->send($admin, 'admin_new_submission', sprintf('admin:%d:app_request:%d', $admin['id'], $request['id']), $t, null, null, $this->baseUrl . '/admin/requests');
        }
    }

    /** @param array<string,mixed> $request */
    public function appRequestDecided(array $request, bool $approved): void
    {
        $user = $this->users->find((int) $request['user_id']);
        if ($user === null) {
            return;
        }
        $loc = (string) $user['locale'];
        $t = $approved
            ? Lang::t($loc, 'notify.app_request_approved', ['title' => (string) $request['title']])
            : Lang::t($loc, 'notify.app_request_rejected', ['title' => (string) $request['title'], 'note' => (string) ($request['admin_note'] ?? '')]);
        $this->send($user, $approved ? 'approved' : 'closed', sprintf('app_request:%d:%s', $request['id'], $approved ? 'approved' : 'rejected'), $t, null, null, $this->baseUrl . '/requests/' . $request['id']);
    }

    /** @param array<string,mixed> $pendingUser */
    public function userPending(array $pendingUser): void
    {
        foreach ($this->users->admins() as $admin) {
            $t = Lang::t((string) $admin['locale'], 'notify.admin_pending_user', ['user' => (string) $pendingUser['name']]);
            $this->send($admin, 'admin_pending_user', sprintf('admin:%d:pending:%d', $admin['id'], $pendingUser['id']), $t, null, null, $this->baseUrl . '/admin/users');
        }
    }

    /** @param array<string,mixed> $user @return array<string,mixed> Slack API response */
    public function test(array $user): array
    {
        if ($this->slack === null || empty($user['slack_user_id'])) {
            return ['ok' => false, 'error' => $this->slack === null ? 'not_configured' : 'not_linked'];
        }
        return $this->slack->dm((string) $user['slack_user_id'], Lang::t((string) $user['locale'], 'notify.test'));
    }

    /** @param array<string,mixed> $user @param array<string,mixed>|null $task */
    private function send(array $user, string $prefKey, string $dedupe, string $text, ?array $task, ?string $quote = null, ?string $link = null): void
    {
        if ($this->slack === null || empty($user['slack_user_id']) || $user['status'] !== Users::STATUS_ACTIVE) {
            return;
        }
        if (!(Users::notifyPrefs($user)[$prefKey] ?? true)) {
            return;
        }
        if (!$this->db->insertIgnore('notifications', ['dedupe_key' => mb_substr($dedupe, 0, 190), 'user_id' => $user['id'], 'created_at' => Clock::now()])) {
            return; // already sent
        }
        $loc = (string) $user['locale'];
        $blocks = [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => self::escape($text)]]];
        if ($quote !== null && trim($quote) !== '') {
            $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '*' . self::escape(Lang::t($loc, 'notify.review_quote')) . "*\n>" . str_replace("\n", "\n>", self::escape(mb_substr($quote, 0, 1500)))]]];
        }
        $buttons = [];
        $url = $link ?? ($task !== null ? $this->baseUrl . '/tasks/' . $task['id'] : null);
        if ($url !== null) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => Lang::t($loc, 'notify.open')], 'url' => $url, 'style' => 'primary'];
        }
        // Members have no GitHub account; only the admin team gets a link to the pull request.
        if ($task !== null && !empty($task['pr_url']) && ($user['role'] ?? '') === Users::ROLE_ADMIN) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => Lang::t($loc, 'notify.github')], 'url' => (string) $task['pr_url']];
        }
        if ($buttons !== []) {
            $blocks[] = ['type' => 'actions', 'elements' => $buttons];
        }
        try {
            $this->slack->dm((string) $user['slack_user_id'], $text, $blocks);
        } catch (\Throwable $e) {
            error_log('[easydev] Slack notification failed: ' . $e->getMessage());
        }
    }

    private static function escape(string $s): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
    }
}
