<?php

declare(strict_types=1);

namespace App\Support;

use Ecommerce\KafkaConsume\KafkaEventEnvelope as SharedKafkaEventEnvelope;

final class KafkaEventEnvelope
{
    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public static function stamp(array $body): array
    {
        return SharedKafkaEventEnvelope::stamp($body);
    }
}
