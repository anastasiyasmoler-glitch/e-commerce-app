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
}