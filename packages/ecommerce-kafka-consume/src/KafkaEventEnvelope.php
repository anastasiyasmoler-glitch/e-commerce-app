<?php

namespace Ecommerce\KafkaConsume;

final class KafkaEventEnvelope
{
    public const DEFAULT_SCHEMA_VERSION = 1;

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public static function stamp(array $body, int $schemaVersion = self::DEFAULT_SCHEMA_VERSION): array
    {
        if (! isset($body['event_id']) || $body['event_id'] === '') {
            $body['event_id'] = self::generateEventId();
        }

        if (! isset($body['occurred_at']) || $body['occurred_at'] === '') {
            $body['occurred_at'] = gmdate('Y-m-d\TH:i:s\Z');
        }

        if (! isset($body['schema_version'])) {
            $body['schema_version'] = $schemaVersion;
        }

        unset($body['traceparent'], $body['tracestate']);

        return $body;
    }

    public static function generateEventId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
