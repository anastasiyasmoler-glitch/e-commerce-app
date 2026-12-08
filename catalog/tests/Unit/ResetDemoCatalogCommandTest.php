<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetDemoCatalogCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_fails_in_production_environment(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('catalog:reset-demo-catalog')
            ->assertFailed();
    }

    public function test_command_fails_when_compose_release_is_enabled(): void
    {
        $this->app['env'] = 'local';
        config(['catalog.allow_demo_reset' => false]);

        $this->artisan('catalog:reset-demo-catalog')
            ->assertFailed();
    }
}
