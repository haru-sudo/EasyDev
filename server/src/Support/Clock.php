<?php

declare(strict_types=1);

namespace EasyDev\Support;

final class Clock
{
    public static ?int $frozen = null;

    public static function now(): int
    {
        return self::$frozen ?? time();
    }
}
