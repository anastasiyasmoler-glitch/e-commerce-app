<?php

namespace Tests;

use Ecommerce\GatewayTrust\GatewayTestHeaders;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array<string, string>
     */
    protected function gatewayHeaders(int $userId, string $email, string $roles, ?string $name = null): array
    {
        return GatewayTestHeaders::identity($userId, $email, $roles, $name);
    }
}
