<?php

namespace Tests\Feature;

use App\Kafka\ArrayKafkaPublisher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_the_identity_provider(): void
    {
        $this->get('/auth/google')
            ->assertRedirect();
    }

    public function test_callback_creates_customer_and_issues_jwt(): void
    {
        $this->fakeGoogleUser('Ada Lovelace', 'ada@example.com', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertGuest();

        $user = User::query()->where('email', 'ada@example.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertSame('google', $user->provider);
        $this->assertSame('sub-ada', $user->provider_id);
        $this->assertNull($user->password);
    }

    public function test_callback_issues_jwt_for_existing_user_with_the_same_verified_email(): void
    {
        $existing = User::factory()->create([
            'email' => 'ada@example.com',
        ]);
        $existing->assignRole('customer');

        $this->fakeGoogleUser('Ada', 'ada@example.com', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertSame(1, User::query()->where('email', 'ada@example.com')->count());
        $linked = $existing->fresh();
        $this->assertTrue($linked->hasRole('customer'));
        $this->assertSame('google', $linked->provider);
        $this->assertSame('sub-ada', $linked->provider_id);
    }

    public function test_callback_does_not_link_unverified_local_account_even_when_google_email_is_verified(): void
    {
        $existing = User::factory()->unverified()->create([
            'email' => 'ada@example.com',
        ]);

        $this->fakeGoogleUser('Ada', 'ada@example.com', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertNull($existing->fresh()->provider);

        $this->assertDatabaseHas('users', [
            'email' => 'google-sub-ada@oauth.local',
            'provider' => 'google',
            'provider_id' => 'sub-ada',
        ]);
    }

    public function test_callback_creates_separate_user_when_email_is_not_verified(): void
    {
        $existing = User::factory()->create([
            'email' => 'ada@example.com',
        ]);

        $this->fakeGoogleUser('Ada', 'ada@example.com', 'sub-ada', false);

        $this->assertOAuthRedirectToFrontend();

        $this->assertTrue($existing->fresh()->provider === null);

        $this->assertDatabaseHas('users', [
            'email' => 'google-sub-ada@oauth.local',
            'provider' => 'google',
            'provider_id' => 'sub-ada',
        ]);
    }

    public function test_callback_creates_user_with_synthetic_email_when_email_is_missing(): void
    {
        $this->fakeGoogleUser('Ada', '', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertDatabaseHas('users', [
            'email' => 'google-sub-ada@oauth.local',
            'provider_id' => 'sub-ada',
        ]);
    }

    public function test_callback_rejects_when_state_is_invalid(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $frontend = rtrim((string) config('auth_urls.frontend_url'), '/');

        $this->get('/auth/google/callback')
            ->assertRedirect("{$frontend}/auth/google/callback?error=cancelled");
    }

    public function test_callback_publishes_user_registered_for_a_new_google_user(): void
    {
        $publisher = $this->app->make(ArrayKafkaPublisher::class);

        $this->fakeGoogleUser('Ada Lovelace', 'ada@example.com', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertCount(1, $publisher->messages);
        $this->assertSame('user.registered', $publisher->messages[0]['topic']);
        $this->assertSame('ada@example.com', $publisher->messages[0]['body']['email']);
    }

    public function test_callback_does_not_publish_user_registered_for_an_existing_email(): void
    {
        $existing = User::factory()->create([
            'email' => 'ada@example.com',
        ]);
        $existing->assignRole('customer');

        $publisher = $this->app->make(ArrayKafkaPublisher::class);
        $publisher->messages = [];

        $this->fakeGoogleUser('Ada', 'ada@example.com', 'sub-ada', true);

        $this->assertOAuthRedirectToFrontend();

        $this->assertSame([], $publisher->messages);
    }

    private function assertOAuthRedirectToFrontend(): void
    {
        $frontend = rtrim((string) config('auth_urls.frontend_url'), '/');

        $response = $this->get('/auth/google/callback');
        $response->assertRedirect();
        $response->assertCookie((string) config('auth.refresh_cookie.name'));

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith("{$frontend}/auth/google/callback#", $location);
        $this->assertStringContainsString('access_token=', $location);
    }

    private function fakeGoogleUser(string $name, string $email, string $id, bool $emailVerified): void
    {
        $oauthUser = SocialiteUser::fake([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'email_verified' => $emailVerified,
        ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($oauthUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
