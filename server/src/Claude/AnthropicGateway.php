<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;

final class AnthropicGateway implements ModelGateway
{
    private Client $client;

    public function __construct(string $apiKey)
    {
        $this->client = new Client(apiKey: $apiKey, requestOptions: ['maxRetries' => 2, 'timeout' => 600]);
    }

    public function stream(array $params, callable $onEvent): array
    {
        $acc = MessageAccumulator::forBetaMessages();
        $stream = $this->client->beta->messages->createStream(...$params);
        foreach ($stream as $event) {
            $acc->accumulate($event);
            $wire = json_decode((string) json_encode($event), true);
            if (is_array($wire)) {
                $onEvent($wire);
            }
        }
        return (array) json_decode((string) json_encode($acc->message()), true);
    }

    public function create(array $params): array
    {
        $msg = $this->client->beta->messages->create(...$params);
        return (array) json_decode((string) json_encode($msg), true);
    }
}
