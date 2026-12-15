<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\TokenResponse;
use App\Services\AuthService;
use App\Services\SocialAuthService;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SocialAuthController extends Controller
{
    public function __construct(
        private readonly SocialAuthService $social,
        private readonly AuthService $auth,
        private readonly TokenResponse $tokens,
    ) {}

    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        $frontend = (string) config('auth_urls.frontend_url');

        try {
            $oauthUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return redirect()->away("{$frontend}/auth/google/callback?error=cancelled");
        }

        $user = $this->social->findOrCreateFromOAuth(
            $oauthUser->getName() ?: (string) $oauthUser->getEmail(),
            $oauthUser->getEmail(),
            'google',
            (string) $oauthUser->getId(),
            (bool) ($oauthUser->user['email_verified'] ?? false),
        );

        return $this->tokens->redirectToFrontend($this->auth->issueForUser($user));
    }
}
