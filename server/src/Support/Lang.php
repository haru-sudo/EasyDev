<?php

declare(strict_types=1);

namespace EasyDev\Support;

/** Server-side strings (notifications, PR bodies). The SPA has its own translation files. */
final class Lang
{
    private const STRINGS = [
        'ja' => [
            'status.drafting' => '作業中',
            'status.waiting_review' => '確認待ち',
            'status.in_review' => '確認中（コメントあり）',
            'status.changes_requested' => '修正依頼あり',
            'status.approved' => '承認されました',
            'status.merged' => 'システムに反映されました。完了です！',
            'status.closed' => '今回は見送りになりました',
            'status.usage_limit' => '依頼者の今日のAI利用上限に達しました',
            'notify.submitted' => '審査に出しました：{title}',
            'notify.admin_updated' => '管理者(システム課)の{admin}さんが「{title}」に手を加えて、審査に出しました。内容はEasyDevで見られます。',
            'notify.status' => '「{title}」の状況：{status}',
            'notify.ci_failed' => '「{title}」の自動チェックが失敗しました。EasyDevでAIに直してもらえます。',
            'notify.admin_submission' => '{user} さんから新しい審査申請：{title}',
            'notify.admin_pending_user' => '{user} さんが利用を申請しています。管理画面で承認してください。',
            'notify.review_quote' => '確認した人からのコメント',
            'notify.open' => 'EasyDevで開く',
            'notify.github' => 'GitHubで見る',
            'notify.test' => 'EasyDevからのテスト通知です。この通知が届いていれば設定は完了です。',
            'pr.requested_by' => '依頼者',
            'pr.footer' => 'このPRは EasyDev からAIの支援を受けて作成されました。',
            'pr.preview' => 'プレビューのスクリーンショット',
            'pr.open_task' => 'EasyDevのタスクを開く',
            'pr.auto_note' => '🤖 依頼をもとにAIが自動で作った修正案です。内容を確認し、必要ならこのブランチを直接修正してからマージしてください。',
            'pr.original_request' => '元の依頼',
            'notify.auto_done' => 'AIが「{title}」の修正案を作り、審査に出しました。',
            'notify.auto_failed' => '「{title}」の修正案を作れませんでした：{reason}',
            'notify.auto_nochange' => '「{title}」について、AIは変更が不要または実行できないと判断しました。詳細はEasyDevで確認できます。',
            'notify.admin_app_request' => '{user} さんから新しいソフトの作成依頼：{title}',
            'notify.app_request_approved' => '新しいソフトの依頼「{title}」が承認されました。作成を始めます。',
            'notify.app_request_rejected' => '新しいソフトの依頼「{title}」は見送りになりました。{note}',
        ],
        'en' => [
            'status.drafting' => 'In progress',
            'status.waiting_review' => 'Waiting for review',
            'status.in_review' => 'In review (comments)',
            'status.changes_requested' => 'Changes requested',
            'status.approved' => 'Approved',
            'status.merged' => 'Live — all done!',
            'status.closed' => 'Not going ahead',
            'status.usage_limit' => 'the requester reached today\'s AI usage limit',
            'notify.submitted' => 'Submitted for review: {title}',
            'notify.admin_updated' => '{admin} from the admin team worked on "{title}" and submitted it for review. You can see the changes in EasyDev.',
            'notify.status' => '"{title}" is now: {status}',
            'notify.ci_failed' => 'Automated checks failed for "{title}". You can ask the AI to fix it in EasyDev.',
            'notify.admin_submission' => 'New review request from {user}: {title}',
            'notify.admin_pending_user' => '{user} is waiting for approval. Please review them in the admin screen.',
            'notify.review_quote' => 'Reviewer comment',
            'notify.open' => 'Open in EasyDev',
            'notify.github' => 'View on GitHub',
            'notify.test' => 'Test notification from EasyDev. If you can read this, notifications work.',
            'pr.requested_by' => 'Requested by',
            'pr.footer' => 'This pull request was created with AI assistance from EasyDev.',
            'pr.preview' => 'Preview screenshot',
            'pr.open_task' => 'Open the EasyDev task',
            'pr.auto_note' => '🤖 This is an AI-generated proposal based on a request. Please review it, push fixes to this branch if needed, then merge.',
            'pr.original_request' => 'Original request',
            'notify.auto_done' => 'The AI prepared a proposal for "{title}" and submitted it for review.',
            'notify.auto_failed' => 'Could not prepare a proposal for "{title}": {reason}',
            'notify.auto_nochange' => 'The AI decided "{title}" needs no change or cannot be done. See EasyDev for details.',
            'notify.admin_app_request' => 'New software request from {user}: {title}',
            'notify.app_request_approved' => 'Your software request "{title}" was approved. Building starts now.',
            'notify.app_request_rejected' => 'Your software request "{title}" was declined. {note}',
        ],
    ];

    /** @param array<string,string> $vars */
    public static function t(string $locale, string $key, array $vars = []): string
    {
        $loc = isset(self::STRINGS[$locale]) ? $locale : 'en';
        $s = self::STRINGS[$loc][$key] ?? self::STRINGS['en'][$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', $v, $s);
        }
        return $s;
    }
}
