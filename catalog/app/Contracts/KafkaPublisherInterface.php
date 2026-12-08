<?php

declare(strict_types=1);

namespace App\Contracts;

interface KafkaPublisherInterface
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function publish(string $topic, array $body, ?string $partitionKey = null): void;
}
