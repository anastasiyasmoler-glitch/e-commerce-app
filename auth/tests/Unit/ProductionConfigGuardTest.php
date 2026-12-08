<?php

namespace Tests\Unit;

use Ecommerce\GatewayTrust\ProductionConfigGuard;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;

class ProductionConfigGuardTest extends TestCase
{
    private string $envFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envFile = tempnam(sys_get_temp_dir(), 'auth-env-');
        file_put_contents($this->envFile, "APP_ENV=production\n");
    }

    protected function tearDown(): void
    {
        if (is_file($this->envFile)) {
            unlink($this->envFile);
        }

        parent::tearDown();
    }

    public function test_jwt_secret_guard_rejects_dev_defaults_in_production(): void
    {
        $this->expectException(\RuntimeException::class);
        ProductionConfigGuard::requireJwtSecret($this->productionApp(), 'local-dev-jwt-secret-change-me-32ch');
    }

    public function test_stripe_webhook_guard_rejects_placeholder_in_production(): void
    {
        $this->expectException(\RuntimeException::class);
        ProductionConfigGuard::requireStripeWebhookSecret($this->productionApp(), 'whsec_placeholder');
    }

    public function test_mock_oidc_guard_rejects_issuer_in_production(): void
    {
        $this->expectException(\RuntimeException::class);
        ProductionConfigGuard::requireNoMockOidcIssuer($this->productionApp(), 'http://oidc:8080/default');
    }

    private function productionApp(): Application
    {
        $app = $this->createMock(Application::class);
        $app->method('environment')->with('production')->willReturn(true);
        $app->method('runningUnitTests')->willReturn(false);
        $app->method('environmentFilePath')->willReturn($this->envFile);

        return $app;
    }
}
