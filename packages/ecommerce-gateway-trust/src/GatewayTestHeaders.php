<?php

declare(strict_types=1);

namespace Ecommerce\GatewayTrust;

final class GatewayTestHeaders
{
    /**
     * @return array<string, string>
     */
    public static function identity(int $userId, string $email, string $roles, ?string $name = null): array
    {
        $secret = (string) env('GATEWAY_TRUST_SECRET', 'test-gateway-trust-secret');
        $headers = [
            'X-Auth-User-Id' => (string) $userId,
            'X-Auth-User-Email' => $email,
            'X-Auth-User-Roles' => $roles,
            'X-Gateway-Trust' => GatewayIdentityHmac::sign($secret, $userId, $email, $roles),
        ];

        if ($name !== null) {
            $headers['X-Auth-User-Name'] = $name;
        }

        return $headers;
    }
}