<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\SanctumServiceProvider;

/**
 * Unauthenticated API requests must receive the standard 401 envelope and
 * never be redirected to the host application's HTML login page.
 */
class UnauthenticatedTest extends TestCase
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
        // Simulate a host application that exposes a named login route.
        Route::get('/login', fn () => 'LOGIN PAGE')->name('login');

        // A host-app API route using the standard api middleware group.
        Route::middleware('api')->get('/orders', fn () => 'orders');

        // A protected route outside the api group, declared via api_paths.
        Route::middleware('auth:sanctum')->get('/custom-api', fn () => 'custom');

        // A plain web route that must keep its normal redirect behaviour.
        Route::middleware(['web', 'auth'])->get('/dashboard', fn () => 'dashboard');
    }

    public function test_log_read_route_returns_401_envelope_without_redirect(): void
    {
        $response = $this->call('GET', '/api_logs');

        $response->assertStatus(200) // fixed HTTP status policy; business code carries the error
            ->assertJsonPath('code', 401)
            ->assertJsonPath('message', 'Unauthenticated')
            ->assertJsonPath('data', []);
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_unauthenticated_message_follows_the_application_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $this->call('GET', '/api_logs')
            ->assertStatus(200)
            ->assertJsonPath('code', 401)
            ->assertJsonPath('message', '未认证');
    }

    public function test_builtin_auth_routes_return_401_envelope_without_accept_header(): void
    {
        $this->call('POST', '/auth/token/refresh')
            ->assertStatus(200)
            ->assertJsonPath('code', 401);
        $this->call('DELETE', '/auth/token')
            ->assertStatus(200)
            ->assertJsonPath('code', 401);
    }

    public function test_host_api_group_route_returns_401_envelope_without_redirect(): void
    {
        Route::middleware(['api', 'auth:sanctum'])->get('/orders-protected', fn () => 'orders');

        $response = $this->call('GET', '/orders-protected');

        $response->assertStatus(200)->assertJsonPath('code', 401);
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_configured_api_path_returns_401_envelope_without_redirect(): void
    {
        config()->set('api.auth.api_paths', ['custom-api']);

        $response = $this->call('GET', '/custom-api');

        $response->assertStatus(200)->assertJsonPath('code', 401);
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_web_route_still_redirects_to_login(): void
    {
        $response = $this->call('GET', '/dashboard');

        $response->assertRedirect('/login');
    }

    public function test_non_api_web_route_keeps_redirect_behaviour(): void
    {
        // A route outside all API detection falls back to Laravel's redirect.
        Route::middleware(['web', 'auth'])->get('/unprotected-api', fn () => 'x');
        $this->call('GET', '/unprotected-api')->assertRedirect('/login');
    }
}
