<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Tests\TestCase;

class SystemConfigTest extends TestCase
{
    public function test_endpoint_returns_login_switches_when_enabled(): void
    {
        $this->app['config']->set('api.auth.sms.enabled', true);
        $this->app['config']->set('api.auth.wechat_qr.enabled', false);

        $this->getJson('/system/config')
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'data' => [
                    'sms_login_enabled' => true,
                    'wechat_qr_login_enabled' => false,
                ],
            ]);
    }

    public function test_endpoint_returns_false_when_both_login_methods_are_disabled(): void
    {
        $this->app['config']->set('api.auth.sms.enabled', false);
        $this->app['config']->set('api.auth.wechat_qr.enabled', false);

        $this->getJson('/system/config')
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'data' => [
                    'sms_login_enabled' => false,
                    'wechat_qr_login_enabled' => false,
                ],
            ]);
    }

    public function test_endpoint_is_publicly_reachable_when_auth_is_disabled(): void
    {
        // TestCase disables api.auth.enabled by default; the system config
        // route must still be registered and respond without authentication.
        $this->app['config']->set('api.auth.enabled', false);

        $this->getJson('/system/config')
            ->assertOk()
            ->assertJson(['code' => 0]);
    }

    public function test_message_follows_current_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $this->getJson('/system/config')
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '系统配置']);
    }
}
