<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Http\Controllers\ApiController;
use Biin2013\LaravelApi\Http\Controllers\IssueTokenController;
use Biin2013\LaravelApi\Http\Controllers\RefreshTokenController;
use Biin2013\LaravelApi\Http\Controllers\RevokeTokenController;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class AuthControllerTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
    }

    protected function defineRoutes($router): void
    {
        Route::post('/test-auth/token', IssueTokenController::class);
        Route::post('/test-auth/refresh', RefreshTokenController::class);
        Route::delete('/test-auth/revoke', RevokeTokenController::class);
    }

    public function test_auth_controllers_extend_api_controller_and_are_single_action(): void
    {
        foreach ($this->authControllerClasses() as $class) {
            $this->assertTrue(is_subclass_of($class, ApiController::class), $class);
            $this->assertTrue(method_exists($class, 'handle'), $class);
        }
    }

    /**
     * @return list<string>
     */
    private function authControllerClasses(): array
    {
        return [IssueTokenController::class, RefreshTokenController::class, RevokeTokenController::class];
    }

    public function test_builtin_routes_point_to_single_action_controllers(): void
    {
        $uses = function (string $method, string $uri) {
            /** @var \Illuminate\Routing\Route $route */
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (in_array($method, $route->methods(), true) && $route->uri() === ltrim($uri, '/')) {
                    return $route->getAction()['uses'] ?? null;
                }
            }

            return null;
        };

        $this->assertSame(IssueTokenController::class . '@__invoke', $uses('POST', 'auth/token'));
        $this->assertSame(RefreshTokenController::class . '@__invoke', $uses('POST', 'auth/token/refresh'));
        $this->assertSame(RevokeTokenController::class . '@__invoke', $uses('DELETE', 'auth/token'));
    }

    public function test_issue_controller_returns_token_envelope(): void
    {
        $user = $this->createStub(Authenticatable::class);
        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 't',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);
        $this->app->instance(TokenServiceInterface::class, $tokens);

        Auth::shouldReceive('attempt')->once()->andReturn(true);
        Auth::shouldReceive('user')->andReturn($user);

        $this->postJson('/test-auth/token', ['username' => 'alice', 'password' => 'secret'])
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'message' => 'token issued',
                'data' => ['access_token' => 't', 'token_type' => 'Bearer', 'expires_in' => 120],
            ]);
    }

    public function test_refresh_and_revoke_require_authentication(): void
    {
        $this->postJson('/test-auth/refresh')->assertOk()->assertJson(['code' => 401]);
        $this->deleteJson('/test-auth/revoke')->assertOk()->assertJson(['code' => 401]);
    }

    public function test_builtin_auth_messages_follow_current_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $user = $this->createStub(Authenticatable::class);
        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn(['access_token' => 't']);
        $tokens->method('refresh')->willReturn(['access_token' => 't']);
        $this->app->instance(TokenServiceInterface::class, $tokens);

        Auth::shouldReceive('attempt')->once()->andReturn(false);
        $this->postJson('/test-auth/token', ['username' => 'alice', 'password' => 'bad'])
            ->assertOk()
            ->assertJson(['code' => 401, 'message' => '凭证错误']);

        Auth::shouldReceive('attempt')->once()->andReturn(true);
        Auth::shouldReceive('user')->andReturn($user);
        Auth::shouldReceive('userResolver')->andReturn(fn () => $user);

        $this->postJson('/test-auth/token', ['username' => 'alice', 'password' => 'secret'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '令牌已签发']);

        $this->postJson('/test-auth/refresh')
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '令牌已刷新']);

        $this->deleteJson('/test-auth/revoke')
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '令牌已吊销']);
    }

    public function test_builtin_auth_messages_fall_back_to_english_for_invalid_credentials(): void
    {
        $this->app->setLocale('en');

        Auth::shouldReceive('attempt')->once()->andReturn(false);
        $this->postJson('/test-auth/token', ['username' => 'alice', 'password' => 'bad'])
            ->assertOk()
            ->assertJson(['code' => 401, 'message' => 'Invalid credentials']);
    }
}
