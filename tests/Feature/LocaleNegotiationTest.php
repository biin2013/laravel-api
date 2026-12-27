<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Route;

/**
 * End-to-end verification that the per-request locale negotiation middleware
 * drives the language of every envelope message.
 */
class LocaleNegotiationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.localization.negotiate', true);
        $app['config']->set('api.system_config.enabled', true);
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('api')->get('/locale/ping', fn () => response()->json(['ok' => true]));
    }

    public function test_accept_language_header_selects_the_message_language(): void
    {
        $this->getJson('/system/config', ['Accept-Language' => 'zh-CN'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '系统配置']);
    }

    public function test_default_accept_language_yields_english(): void
    {
        $this->getJson('/system/config', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => 'system config']);
    }

    public function test_unsupported_language_falls_back_to_the_default_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $this->getJson('/system/config', ['Accept-Language' => 'fr-FR'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => '系统配置']);
    }
}
