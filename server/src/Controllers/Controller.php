<?php

declare(strict_types=1);

namespace EasyDev\Controllers;

use EasyDev\App;
use EasyDev\Auth\Users;
use EasyDev\Http\HttpException;

abstract class Controller
{
    public function __construct(protected App $app) {}

    /** @return array<string,mixed> */
    protected function requireUser(): array
    {
        $u = $this->app->user();
        if ($u === null) {
            throw HttpException::unauthorized();
        }
        if ($u['status'] !== Users::STATUS_ACTIVE) {
            throw new HttpException(403, 'pending_approval', 'Your account is waiting for administrator approval.');
        }
        return $u;
    }

    /** @return array<string,mixed> */
    protected function requireAdmin(): array
    {
        $u = $this->requireUser();
        if ($u['role'] !== Users::ROLE_ADMIN) {
            throw HttpException::forbidden('Administrators only');
        }
        return $u;
    }

    protected static function str(mixed $v, int $max = 10000): string
    {
        $s = is_scalar($v) ? trim((string) $v) : '';
        return mb_substr($s, 0, $max);
    }
}
