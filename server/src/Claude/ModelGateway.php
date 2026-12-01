<?php

declare(strict_types=1);

namespace EasyDev\Claude;

/** Boundary to the Claude API so the relay can be tested without network access. */
interface ModelGateway
{
    /**
     * Stream a Messages request. $onEvent receives each raw event in wire shape.
     * @param array<string,mixed> $params named parameters for beta messages createStream
     * @param callable(array<string,mixed>):void $onEvent
     * @return array<string,mixed> the final accumulated message in wire shape
     */
    public function stream(array $params, callable $onEvent): array;

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed> message in wire shape
     */
    public function create(array $params): array;
}
