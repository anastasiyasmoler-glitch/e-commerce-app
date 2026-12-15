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
            ->postJson('/catalog-admin/gateway-login')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeaders($headers)
            ->get('/catalog-admin')
            ->assertOk();

        $this->get('/catalog-admin')
            ->assertOk();
    }

    public function test_html_gateway_login_redirects_to_filament(): void
    {
        $headers = GatewayTestHeaders::identity(1, 'admin@example.com', 'admin', 'Admin');

        $this->withHeaders($headers)
            ->post('/catalog-admin/gateway-login')
            ->assertRedirect('/catalog-admin');
    }

    public function test_filament_session_survives_empty_gateway_headers_from_nginx(): void
    {
        $headers = GatewayTestHeaders::identity(99, 'staff@example.com', 'admin', 'Staff');

        $this->withHeaders($headers)
            ->postJson('/catalog-admin/gateway-login')
            ->assertOk();

        $this->withHeaders([
            'X-Auth-User-Id' => '',
            'X-Auth-User-Email' => '',
            'X-Auth-User-Name' => '',
            'X-Auth-User-Roles' => '',
            'X-Gateway-Trust' => '',
        ])->get('/catalog-admin')
            ->assertOk();
    }
}
