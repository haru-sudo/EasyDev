<?php

declare(strict_types=1);

namespace EasyDev\Http;

/** A response whose body is produced by a callback (SSE, archive proxy). */
final class StreamedResponse extends Response
{
    /** @param callable():void $producer @param array<string,string> $headers */
    public function __construct(private $producer, array $headers = [], int $status = 200)
    {
        parent::__construct($status, '', $headers);
    }

    public function send(): void
    {
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        @ini_set('implicit_flush', '1');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header("$k: $v");
        }
        ($this->producer)();
    }
}
