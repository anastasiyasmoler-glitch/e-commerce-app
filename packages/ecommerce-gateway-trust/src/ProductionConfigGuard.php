<?php

namespace Ecommerce\GatewayTrust;

use Illuminate\Contracts\Foundation\Application;

/**
 * Skip production secret enforcement until a real .env exists (e.g. composer install in CI).
 */
final class ProductionConfigGuard
{
    public static function shouldEnforceSecrets(Application $app): bool
    {
        if (! $app->environment('production') || $app->runningUnitTests()) {
            return false;
        }

        $envPath = $app->environmentFilePath();

        return $envPath !== '' && is_file($envPath);
    }

    /**
     * SECU-7: in production do not trust all proxies (rate-limit / XFF bypass).
     */
    public static function requireExplicitTrustedProxies(Application $app, mixed $trustedConfig): void
    {
        if (! self::shouldEnforceSecrets($app)) {
            return;
        }

        $trusted = is_string($trustedConfig) ? trim($trustedConfig) : '';

        if ($trusted === '' || $trusted === '*') {
            throw new \RuntimeException(
                'Set TRUSTED_PROXIES to gateway/Docker CIDRs in production (not empty or *).',
            );
        }
    }

    /**
     * SECU-12: never run production with debug responses enabled.
     */
    public static function requireDebugDisabled(Application $app): void
    {
        if (! self::shouldEnforceSecrets($app)) {
            return;
        }

        if (filter_var(config('app.debug'), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('APP_DEBUG must be false in production.');
        }
    }

    /**
     * SECU-10: refuse production boot when JWT signing uses a dev/empty secret.
     */
    public static function requireJwtSecret(Application $app, mixed $secret): void
    {
        if (! self::shouldEnforceSecrets($app)) {
            return;
        }

        $jwtSecret = is_string($secret) ? trim($secret) : '';

        if ($jwtSecret === ''
            || strlen($jwtSecret) < 32
            || str_contains($jwtSecret, 'change-me')
            || str_contains($jwtSecret, 'local-dev-jwt-secret')) {
            throw new \RuntimeException('Set JWT_SECRET to a unique value with at least 32 characters in production.');
        }
    }

    /**
     * SECU-11 / SAGA-14: Stripe webhook verification must not use placeholders in production.
     */
    /**
     * SECU-2: mock OIDC issuer (dev mock-oauth profile) must not be enabled in production.
     */
    public static function requireNoMockOidcIssuer(Application $app, mixed $issuer): void
    {
        if (! self::shouldEnforceSecrets($app)) {
            return;
        }

        $oidcIssuer = is_string($issuer) ? trim($issuer) : '';

        if ($oidcIssuer !== '') {
            throw new \RuntimeException(
                'OIDC_ISSUER must be empty in production; use real Google OAuth credentials only.',
            );
        }
    }

    public static function requireStripeWebhookSecret(Application $app, mixed $secret): void
    {
        if (! self::shouldEnforceSecrets($app)) {
            return;
        }

        if (
            ! is_string($secret)
            || trim($secret) === ''
            || $secret === 'whsec_'
            || str_contains($secret, 'placeholder')
            || str_contains($secret, 'whsec_placeholder')
        ) {
            throw new \RuntimeException('STRIPE_WEBHOOK_SECRET must be set to a real webhook signing secret in production.');
        }
    }
}