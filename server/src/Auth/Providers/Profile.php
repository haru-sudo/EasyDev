<?php

declare(strict_types=1);

namespace EasyDev\Auth\Providers;

/** Normalised user profile returned by every login provider. */
final class Profile
{
    /** @param array<string,mixed> $extra */
    public function __construct(
        public readonly string $subject,
        public readonly ?string $email,
        public readonly bool $emailVerified,
        public readonly string $name,
        public readonly ?string $avatarUrl = null,
        public readonly array $extra = [],
    ) {}
}
