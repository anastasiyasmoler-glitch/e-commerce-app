<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Ecommerce\GatewayTrust\GatewayTestHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_without_gateway_headers_is_rejected(): void
    {
        $this->get('/catalog-admin')
            ->assertForbidden();
    }

    public function test_invalid_gateway_trust_signature_is_rejected(): void
    {
        $headers = GatewayTestHeaders::identity(1, 'admin@example.com', 'admin', 'Admin');
        $headers['X-Gateway-Trust'] = 'invalid';

        $this->withHeaders($headers)
            ->get('/catalog-admin')
            ->assertUnauthorized();
    }

    public function test_filament_session_cleared_when_gateway_role_is_no_longer_admin(): void
    {
        Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);

        $adminHeaders = GatewayTestHeaders::identity(1, 'admin@example.com', 'admin', 'Admin');
        $this->withHeaders($adminHeaders)
            ->get('/catalog-admin')
            ->assertOk();

        $analystHeaders = GatewayTestHeaders::identity(1, 'admin@example.com', 'analyst', 'Analyst');
        $this->withHeaders($analystHeaders)
            ->get('/catalog-admin')
            ->assertForbidden();
    }

    public function test_gateway_admin_headers_strip_token_query_and_keep_session(): void
    {
        Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);

        $headers = GatewayTestHeaders::identity(1, 'admin@example.com', 'admin', 'Admin');

        $this->withHeaders($headers)
            ->get('/catalog-admin/stores?token=access-jwt-from-memory')
            ->assertRedirect('/catalog-admin/stores');

        $this->withHeaders($headers)
            ->get('/catalog-admin/stores')
            ->assertOk()
            ->assertSee('Nordic Home');
    }

    public function test_logout_redirects_to_gateway_admin_analytics(): void
    {
        $user = User::factory()->create();

        $headers = GatewayTestHeaders::identity(
            (int) $user->id,
            (string) $user->email,
            'admin',
            (string) $user->name,
        );

        $this->withHeaders($headers)->actingAs($user)->get('/catalog-admin');

        $this->withHeaders($headers)
            ->actingAs($user)
            ->post('/catalog-admin/logout', ['_token' => csrf_token()])
            ->assertRedirect(rtrim((string) config('app.admin_url'), '/').'/analytics');
    }
}
