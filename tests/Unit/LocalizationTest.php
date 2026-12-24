<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Error\Handler;
use Biin2013\LaravelApi\Facades\Resp;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Http\Request;

class LocalizationTest extends TestCase
{
    public function test_default_locale_returns_english_messages(): void
    {
        $this->assertSame('Forbidden', Resp::fail(HttpStatus::FORBIDDEN)->message);
        $this->assertSame('ok', Resp::success()->message);
    }

    public function test_messages_follow_the_current_application_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $this->assertSame('禁止访问', Resp::fail(HttpStatus::FORBIDDEN)->message);
        $this->assertSame('成功', Resp::success()->message);

        $this->app->setLocale('en');

        $this->assertSame('Forbidden', Resp::fail(HttpStatus::FORBIDDEN)->message);
        $this->assertSame('ok', Resp::success()->message);
    }

    public function test_hyphenated_locale_uses_underscore_translations(): void
    {
        $this->app->setLocale('zh-CN');

        $this->assertSame('禁止访问', Resp::fail(HttpStatus::FORBIDDEN)->message);
    }

    public function test_missing_locale_falls_back_to_the_configured_fallback(): void
    {
        $this->app->setLocale('fr');

        $this->assertSame('Forbidden', Resp::fail(HttpStatus::FORBIDDEN)->message);
    }

    public function test_locale_maps_can_be_registered_for_business_codes(): void
    {
        $registry = $this->app->make(ErrorCodeRegistry::class);
        $registry->claimSegment('order', 10000, 10999);
        $registry->register(10001, [
            'en' => 'Order not found',
            'zh_CN' => '订单不存在',
        ], 'order');

        $this->app->setLocale('zh_CN');
        $this->assertSame('订单不存在', Resp::fail(10001)->message);
        $this->assertSame('Order not found', $registry->message(10001, 'en'));
    }

    public function test_explicit_translation_keys_are_resolved(): void
    {
        $this->app->setLocale('zh_CN');

        $this->assertSame('禁止访问', Resp::fail(10001, 'api::errors.403')->message);
        $this->assertSame('禁止访问', api_fail(10001, 'api::errors.403')->message);
    }

    public function test_api_exception_resolves_localized_message_definitions(): void
    {
        $this->app->setLocale('zh_CN');
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(
            Request::create('/api/x'),
            ApiException::of(10001, message: ['en' => 'Order missing', 'zh_CN' => '订单不存在'])
        );

        $body = json_decode($response->getContent(), true);
        $this->assertSame('订单不存在', $body['message']);
    }

    public function test_null_message_resolves_unregistered_code_from_translation_file(): void
    {
        $this->app['translator']->addLines(['errors.10001' => 'Order not found'], 'en', 'api');
        $this->app['translator']->addLines(['errors.10001' => '订单不存在'], 'zh_CN', 'api');
        $handler = $this->app->make(Handler::class);

        $this->app->setLocale('zh_CN');
        $response = $handler->render(Request::create('/api/x'), ApiException::of(10001, ['id' => 9]));
        $body = json_decode($response->getContent(), true);
        $this->assertSame(10001, $body['code']);
        $this->assertSame('订单不存在', $body['message']);
        $this->assertSame(['id' => 9], $body['data']);

        $this->app->setLocale('en');
        $response = $handler->render(Request::create('/api/x'), ApiException::of(10001));
        $this->assertSame('Order not found', json_decode($response->getContent(), true)['message']);
    }

    public function test_explicit_message_skips_code_lookup(): void
    {
        $this->app['translator']->addLines(['errors.10001' => 'Order not found'], 'en', 'api');
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(Request::create('/api/x'), ApiException::of(10001, message: 'Custom reason'));

        $this->assertSame('Custom reason', json_decode($response->getContent(), true)['message']);
    }

    public function test_unknown_code_without_translation_falls_back_to_success_message(): void
    {
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(Request::create('/api/x'), ApiException::of(99999));

        $this->assertSame('ok', json_decode($response->getContent(), true)['message']);
    }

    public function test_exported_codes_follow_the_current_locale(): void
    {
        $this->app->setLocale('zh_CN');

        $this->assertSame('禁止访问', $this->app->make(ErrorCodeRegistry::class)->all()[HttpStatus::FORBIDDEN]);
    }

    public function test_module_translation_namespace_is_resolved(): void
    {
        $path = sys_get_temp_dir() . '/api-module-lang-' . uniqid();
        mkdir($path . '/en', 0777, true);
        mkdir($path . '/zh_CN', 0777, true);
        file_put_contents($path . '/en/errors.php', "<?php return ['not_found' => 'Order not found'];");
        file_put_contents($path . '/zh_CN/errors.php', "<?php return ['not_found' => '订单不存在'];");

        try {
            $this->app['translator']->addNamespace('order', $path);
            $this->app->setLocale('zh_CN');

            $this->assertSame('订单不存在', Resp::fail(10001, 'order::errors.not_found')->message);
        } finally {
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($path);
        }
    }

    public function test_disabling_localization_returns_the_raw_definition(): void
    {
        $this->app['config']->set('api.localization.enabled', false);

        $this->assertSame('api::errors.403', Resp::fail(HttpStatus::FORBIDDEN)->message);
    }
}
