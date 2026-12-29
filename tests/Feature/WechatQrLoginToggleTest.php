<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Tests\TestCase;

class WechatQrLoginToggleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.wechat_qr.enabled', false);
        $app['config']->set('api.auth.routes.wechat_qr', true);
    }

    public function test_wechat_qr_method_is_not_registered_when_disabled(): void
    {
        $this->assertFalse($this->app->make(LoginMethodManager::class)->has('wechat_qr'));
    }

    public function test_wechat_qr_routes_are_not_loaded_when_disabled(): void
    {
        $this->postJson('/auth/wechat/qr')->assertOk()->assertJson(['code' => 404]);
        $this->postJson('/auth/wechat/qr/status', ['scene_id' => 'x'])->assertOk()->assertJson(['code' => 404]);
    }

    public function test_wechat_qr_login_is_rejected_at_token_endpoint_when_disabled(): void
    {
        $this->postJson('/auth/token/wechat_qr', [
            'scene_id' => 'ignored',
        ])
            ->assertOk()
            ->assertJson(['code' => 400, 'message' => 'Unsupported login method']);
    }
}
