<?php

/**
 * Optional cron job: moves automatic AI proposals forward, re-syncs open pull requests
 * (in case a webhook was missed) and removes old data. Example (every 5 minutes):
 *   * /5 * * * * php /path/to/easydev/server/cron.php
 */

declare(strict_types=1);

use EasyDev\App;
use EasyDev\Support\Config;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';

$app = new App(Config::load());
if (!$app->installed()) {
    fwrite(STDERR, "EasyDev is not installed.\n");
    exit(1);
}
$sync = $app->statusSync();
$n = 0;
foreach ($sync->openTasks(100) as $task) {
    try {
        $sync->sync($task);
        $n++;
    } catch (Throwable $e) {
        fwrite(STDERR, "task {$task['id']}: {$e->getMessage()}\n");
    }
}
// AI proposals for "just request it" tasks (moves them forward if the host cannot work in the background)
$auto = 0;
if ($app->settings()->has('anthropic_api_key')) {
    $auto = (new \EasyDev\Agent\AutoRunner($app))->runPending(240);
}
$db = $app->db();
// Workspaces of finished tasks
foreach ($db->all("SELECT id FROM tasks WHERE mode = 'auto' AND auto_state IN ('done','failed') AND updated_at < ?", [time() - 86400]) as $t) {
    \EasyDev\Agent\ServerWorkspace::remove((int) $t['id']);
}
$db->run('DELETE FROM notifications WHERE created_at < ?', [time() - 90 * 86400]);
$db->run('DELETE FROM usage_logs WHERE created_at < ?', [time() - 400 * 86400]);
echo "synced $n task(s), ran $auto automatic task(s)\n";
