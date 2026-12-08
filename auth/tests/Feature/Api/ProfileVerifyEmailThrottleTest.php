<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class ProfileVerifyEmailThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withMiddleware(ThrottleRequests::class);
    }

    public function test_verify_email_returns_429_when_user_exceeds_rate_limit(): void
    {
        $user = User::factory()->create([
            'phone' => '375294444444',
        ]);
        $user->assignRole('customer');

        $login = $this->postJson('/login', [
            'email' => $user->email,
            'password' => static::VALID_PASSWORD,
        ])->assertOk();

        $headers = [
            'Authorization' => 'Bearer '.$login->json('access_token'),
        ];

        foreach (range(1, 10) as $attempt) {
            $this->postJson('/profile/verify-email', [
                'token' => str_pad((string) $attempt, 6, '0', STR_PAD_LEFT),
            ], $headers)->assertUnprocessable();
        }

        $this->postJson('/profile/verify-email', [
            'token' => '000011',
        ], $headers)->assertStatus(429);
    }
}
