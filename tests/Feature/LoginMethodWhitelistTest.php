<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsLoginMethod;
use Biin2013\LaravelApi\Tests\TestCase;

class LoginMethodWhitelistTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.default_method', 'sms');
        $app['config']->set('api.auth.methods', ['sms' => FakeSmsLoginMethod::class]);
        $app['config']->set('api.auth.allowed_methods', ['sms']);
    }

    public function test_allowed_methods_rejects_disabled_builtin_password_method(): void
    {
        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn(['access_token' => 'issued-token']);
        $this->app->instance(TokenServiceInterface::class, $tokens);

        $this->postJson('/auth/token', ['phone' => '13800138000', 'code' => '1234'])
            ->assertOk()
            ->assertJson(['code' => 0]);

        $this->postJson('/auth/token/password', ['username' => 'alice', 'password' => 'secret'])
            ->assertOk()
            ->assertJson(['code' => 400, 'data' => ['method' => 'password']]);
    }
}
