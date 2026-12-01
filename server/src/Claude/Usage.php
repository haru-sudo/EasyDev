<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Db\Database;
use EasyDev\Support\Clock;
use EasyDev\Support\Settings;

final class Usage
{
    public function __construct(private Database $db, private Settings $settings) {}

    /** Weighted tokens: cache reads are cheap, so they count as one tenth. */
    public static function weight(int $input, int $output, int $cacheRead, int $cacheWrite): int
    {
        return $input + $output + $cacheWrite + intdiv($cacheRead, 10);
    }

    /** @param array<string,mixed> $user */
    public function dailyLimit(array $user): int
    {
        if ($user['daily_token_limit'] !== null) {
            return (int) $user['daily_token_limit'];
        }
        return (int) $this->settings->get('default_daily_token_limit');
    }

    public function usedToday(int $userId): int
    {
        $since = (int) strtotime('today', Clock::now());
        $row = $this->db->one('SELECT COALESCE(SUM(input_tokens),0) i, COALESCE(SUM(output_tokens),0) o, COALESCE(SUM(cache_read_tokens),0) cr, COALESCE(SUM(cache_write_tokens),0) cw FROM usage_logs WHERE user_id = ? AND created_at >= ?', [$userId, $since]);
        return self::weight((int) $row['i'], (int) $row['o'], (int) $row['cr'], (int) $row['cw']);
    }

    /** @param array<string,mixed> $user */
    public function allowed(array $user): bool
    {
        $limit = $this->dailyLimit($user);
        return $limit <= 0 || $this->usedToday((int) $user['id']) < $limit;
    }

    public function record(int $userId, ?int $taskId, string $model, int $input, int $output, int $cacheRead, int $cacheWrite): void
    {
        $this->db->insert('usage_logs', [
            'user_id' => $userId,
            'task_id' => $taskId,
            'model' => $model,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cache_read_tokens' => $cacheRead,
            'cache_write_tokens' => $cacheWrite,
            'created_at' => Clock::now(),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function summary(int $days = 30): array
    {
        $since = Clock::now() - $days * 86400;
        return $this->db->all('SELECT u.id, u.name, COUNT(l.id) calls, COALESCE(SUM(l.input_tokens),0) input_tokens, COALESCE(SUM(l.output_tokens),0) output_tokens, COALESCE(SUM(l.cache_read_tokens),0) cache_read_tokens, COALESCE(SUM(l.cache_write_tokens),0) cache_write_tokens FROM users u LEFT JOIN usage_logs l ON l.user_id = u.id AND l.created_at >= ? GROUP BY u.id, u.name ORDER BY output_tokens DESC', [$since]);
    }
}
