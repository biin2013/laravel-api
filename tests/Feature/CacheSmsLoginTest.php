<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsSender;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;

class CacheSmsLoginTest extends TestCase
{
    protected FakeSmsSender $sender;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.routes.sms_code', true);
        $app['config']->set('api.auth.sms.enabled', true);
        $app['config']->set('api.auth.sms.driver', 'cache');
        $app['config']->set('api.auth.sms.cooldown', 0);
        $app['config']->set('cache.default', 'array');

        // Bind the fake sender before the provider boots so the auto-registered
        // SmsLoginMethod resolves it during boot-time instantiation.
        $this->sender = new FakeSmsSender();
        $app->instance(SmsSenderInterface::class, $this->sender);
    }

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_cache_driver_stores_and_verifies_code(): void
    {
        $this->stubTokenService();
        $user = new User();
        Auth::shouldReceive('getProvider')->andReturn($this->makeProvider($user));

        $response = $this->postJson('/auth/sms/code', ['phone' => '13800138000'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => 'verification code sent']);

        $serial = $response->json('data.serial');
        $this->assertIsString($serial);
        $this->assertNotEmpty($serial);

        $code = $this->sender->lastCode();
        $this->assertNotNull($code);

        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_cache_driver_rejects_replayed_code(): void
    {
        $this->stubTokenService();
        $user = new User();
        Auth::shouldReceive('getProvider')->andReturn($this->makeProvider($user));

        $response = $this->postJson('/auth/sms/code', ['phone' => '13800138000'])->assertOk();
        $serial = $response->json('data.serial');
        $code = $this->sender->lastCode();

        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 0]);

        // Reusing the same serial+code must fail (single-use).
        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 422]);
    }

    protected function makeProvider(User $user): \Illuminate\Contracts\Auth\UserProvider
    {
        $provider = $this->createStub(\Illuminate\Contracts\Auth\UserProvider::class);
        $provider->method('retrieveByCredentials')->willReturn($user);

        return $provider;
    }
}
