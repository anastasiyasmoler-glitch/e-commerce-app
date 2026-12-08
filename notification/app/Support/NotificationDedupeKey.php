<?php

declare(strict_types=1);

namespace App\Support;

final class NotificationDedupeKey
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public static function forEvent(string $event, string $recipient, array $payload): string
    {
        $normalizedRecipient = strtolower(trim($recipient));
        $parts = [$event, $normalizedRecipient];

        if (isset($payload['order_id'])) {
            $parts[] = 'order:'.(string) $payload['order_id'];
        } elseif (isset($payload['user_id'])) {
            $parts[] = 'user:'.(string) $payload['user_id'];
        } else {
            ksort($payload);
            $parts[] = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        }

        return hash('sha256', implode("\0", $parts));
    }
}
