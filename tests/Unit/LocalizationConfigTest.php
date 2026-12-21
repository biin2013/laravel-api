<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Facades\Resp;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;

class LocalizationConfigTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.locale', 'zh_CN');
    }

    public function test_app_locale_config_selects_the_message_language(): void
    {
        $this->assertSame('zh_CN', $this->app->getLocale());
        $this->assertSame('禁止访问', Resp::fail(HttpStatus::FORBIDDEN)->message);
        $this->assertSame('成功', Resp::success()->message);
    }
}
