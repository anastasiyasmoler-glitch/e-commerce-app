<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Http\Cookies\RefreshTokenCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class TokenResponse
{
    public function __construct(
        private readonly RefreshTokenCookie $refreshCookie,
    ) {}

    /**
     * @param  array{access_token: string, refresh_token: string, token_type: string, expires_in: int}  $tokens
     */
    public function make(array $tokens, int $status = 200): JsonResponse
    {
        $refresh = $tokens['refresh_token'];
        unset($tokens['refresh_token']);

        return response()->json($tokens, $status)
            ->withCookie($this->refreshCookie->make($refresh));
    }

    /**
     * @param  array{access_token: string, refresh_token: string, token_type: string, expires_in: int}  $tokens
     */
    public function redirectToFrontend(array $tokens): RedirectResponse
    {
        $refresh = $tokens['refresh_token'];
        unset($tokens['refresh_token']);

        $frontend = (string) config('auth_urls.frontend_url');
        $fragment = http_build_query($tokens, '', '&', PHP_QUERY_RFC3986);

        return redirect()->away("{$frontend}/auth/google/callback#{$fragment}")
            ->withCookie($this->refreshCookie->make($refresh));
    }
}
