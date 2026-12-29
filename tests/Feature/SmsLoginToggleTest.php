<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Tests\TestCase;

class SmsLoginToggleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.sms.enabled', false);
        $app['config']->set('api.auth.routes.sms_code', true);
    }

    public function test_sms_method_is_not_registered_when_disabled(): void
    {
        $this->assertFalse($this->app->make(LoginMethodManager::class)->has('sms'));
    }

    public function test_sms_code_route_is_not_loaded_when_disabled(): void
    {
        $this->postJson('/auth/sms/code', ['phone' => '13800138000'])
            ->assertOk()
            ->assertJson(['code' => 404]);
    }

    public function test_sms_login_is_rejected_at_token_endpoint_when_disabled(): void
    {
        $this->postJson('/auth/token/sms', [
            'phone' => '13800138000',
            'serial' => 'ignored',
            'code' => '123456',
        ])
            ->assertOk()
            ->assertJson(['code' => 400, 'message' => 'Unsupported login method']);
    }
}
