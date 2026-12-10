<?php

namespace Tests\Feature;

use Ecommerce\GatewayTrust\GatewayTestHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogAdminGatewayLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_gateway_login_establishes_filament_session_without_query_token(): void
    {
        $headers = GatewayTestHeaders::identity(1, 'admin@example.com', 'admin', 'Admin');

        $this->withHeaders($headers)
            ->post('/catalog-admin/gateway-login')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeaders($headers)
            ->get('/catalog-admin')
            ->assertOk();

        $this->get('/catalog-admin')
            ->assertOk();
    }
}
