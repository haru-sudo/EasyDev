<?php

declare(strict_types=1);

namespace EasyDev\Auth\Providers;

/** Thrown when a provider login succeeded but the account is not allowed (wrong workspace, domain, ...). */
final class LoginDenied extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
