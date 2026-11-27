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
}