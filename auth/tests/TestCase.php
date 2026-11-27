<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /** @see AppServiceProvider::boot() Password::defaults() */
    protected const VALID_PASSWORD = 'ValidPass1word';

    protected const NEW_VALID_PASSWORD = 'NewValidPass2word';

    public function createApplication()
    {
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->app['auth']->shouldUse('web');

        if (! Schema::hasTable('roles')) {
            return;
        }

        foreach (['admin', 'customer', 'analyst'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
