<?php

namespace Tests\Unit;

use App\Contracts\Auth\RefreshTokenStore;
use App\Exceptions\AuthTokenStoreUnavailableException;
use App\Infrastructure\Auth\TymonTokenIssuer;
use Illuminate\Database\QueryException;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\JWTAuth;

class TymonTokenIssuerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_user_from_access_token_returns_null_for_invalid_jwt(): void
    {
        $jwt = Mockery::mock(JWTAuth::class);
        $jwt->shouldReceive('setToken')->with('bad-token')->andReturnSelf();
        $jwt->shouldReceive('getPayload')->andThrow(new TokenBlacklistedException);

        $issuer = new TymonTokenIssuer(Mockery::mock(RefreshTokenStore::class), $jwt);

        $this->assertNull($issuer->userFromAccessToken('bad-token'));
    }

    public function test_user_from_access_token_throws_when_storage_is_unavailable(): void
    {
        $storeError = new QueryException('pgsql', 'select 1', [], new \Exception('connection refused'));

        $jwt = Mockery::mock(JWTAuth::class);
        $jwt->shouldReceive('setToken')->with('valid-looking')->andReturnSelf();
        $jwt->shouldReceive('getPayload')->andThrow(new TokenBlacklistedException('blacklist', 0, $storeError));

        $issuer = new TymonTokenIssuer(Mockery::mock(RefreshTokenStore::class), $jwt);

        $this->expectException(AuthTokenStoreUnavailableException::class);

        $issuer->userFromAccessToken('valid-looking');
    }
}
