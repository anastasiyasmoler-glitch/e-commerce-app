<?php

declare(strict_types=1);

namespace Ecommerce\GatewayTrust;

final class GatewayIdentityHmac
{
    public static function sign(string $secret, int $userId, string $email, string $roles): string
    {
        $payload = $userId.'|' . $email . '|' . $roles;

        return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '=');
    }

    public static function verify(string $secret, string $token, int $userId, string $email, string $roles): bool
    {
        if ($secret === '' || $token === '') {
            return false;
        }

        return hash_equals(self::sign($secret, $userId, $email, $roles), $token);
    }
}