<?php

declare(strict_types=1);

namespace EasyDev\Http;

final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function notFound(string $what = 'Not found'): self
    {
        return new self(404, 'not_found', $what);
    }

    public static function forbidden(string $msg = 'Forbidden'): self
    {
        return new self(403, 'forbidden', $msg);
    }

    public static function badRequest(string $msg, string $code = 'bad_request'): self
    {
        return new self(400, $code, $msg);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'unauthorized', 'Login required');
    }
}
