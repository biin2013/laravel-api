<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Http\Middleware\ForceJsonRequest;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Auth\Middleware\Authenticate;
use Laravel\Sanctum\SanctumServiceProvider;

/**
 * Reproduces the case where the host app configures a guest redirect to a
 * `login` route that does not exist (typical for a pure API app). The auth
 * middleware must still produce the standard 401 envelope, not a 500.
 */
class LoginRouteMissingTest extends TestCase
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
    }

    protected function defineRoutes($router): void
    {
        // No `login` route on purpose. Simulate the host app's
        // redirectGuestsTo('login') configuration.
        Authenticate::redirectUsing(fn () => route('login'));
    }

    protected function tearDown(): void
    {
        Authenticate::redirectUsing(fn () => null);
        parent::tearDown();
    }

    public function test_api_logs_returns_401_when_login_route_is_missing(): void
    {
        $response = $this->call('GET', '/api_logs');

        $response->assertStatus(200)
            ->assertJsonPath('code', 401)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_force_json_middleware_is_registered_in_api_group(): void
    {
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);

        $this->assertContains(ForceJsonRequest::class, $kernel->getMiddlewareGroups()['api']);
    }

}
