<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Http\Middleware\ForceJsonRequest;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Auth\Middleware\Authenticate;
use Laravel\Sanctum\SanctumServiceProvider;

/**
 * In a real Laravel app the HTTP Kernel is resolved from public/index.php
 * before service providers boot. This case forces that ordering by resolving
 * the Kernel in defineEnvironment(), which runs before BootProviders.
 */
class EarlyKernelLoginRouteMissingTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [SanctumServiceProvider::class]);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('auth.guards.sanctum', ['driver' => 'sanctum', 'provider' => 'users']);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.log.enabled', true);
        $app['config']->set('api.log.async', false);
        $app['config']->set('api.log_read.enabled', true);

        // Real-app ordering: Kernel resolved before providers boot.
        $app->make(\Illuminate\Contracts\Http\Kernel::class);
    }

    protected function defineRoutes($router): void
    {
        Authenticate::redirectUsing(fn () => route('login'));
    }

    protected function tearDown(): void
    {
        Authenticate::redirectUsing(fn () => null);
        parent::tearDown();
    }

    public function test_force_json_is_registered_when_kernel_is_resolved_early(): void
    {
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $this->assertContains(ForceJsonRequest::class, $kernel->getMiddlewareGroups()['api']);
    }

    public function test_api_logs_returns_401_when_kernel_is_resolved_early(): void
    {
        $this->call('GET', '/api_logs')
            ->assertStatus(200)
            ->assertJsonPath('code', 401)
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
