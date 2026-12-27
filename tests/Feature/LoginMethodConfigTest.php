<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Tests\Fixtures\FakePasswordLoginMethod;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsLoginMethod;
use Biin2013\LaravelApi\Tests\TestCase;

class LoginMethodConfigTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.default_method', 'sms');
        $app['config']->set('api.auth.methods', [
            'password' => FakePasswordLoginMethod::class,
            'sms' => FakeSmsLoginMethod::class,
        ]);
    }

    protected function stubTokenService(): void
    {
        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 'issued-token',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);
        $this->app->instance(TokenServiceInterface::class, $tokens);
    }

    public function test_default_method_is_switched_by_configuration(): void
    {
        $this->stubTokenService();

        $this->postJson('/auth/token', ['phone' => '13800138000', 'code' => '1234'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_configuration_replaces_builtin_password_method(): void
    {
        $this->stubTokenService();

        $this->postJson('/auth/token/password', ['ticket' => 'custom'])
            ->assertOk()
            ->assertJson(['code' => 0]);
    }

}
