<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Http\Middleware\SetLocale;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Http\Request;

class SetLocaleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.localization.negotiate', true);
    }

    protected function middleware(): SetLocale
    {
        return new SetLocale();
    }

    protected function dispatch(Request $request): void
    {
        $this->middleware()->handle($request, fn () => null);
    }

    public function test_accept_language_header_selects_a_supported_locale(): void
    {
        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN,zh;q=0.9,en;q=0.8',
        ]);

        $this->dispatch($request);

        $this->assertSame('zh_CN', $this->app->getLocale());
    }

    public function test_accept_language_falls_back_to_the_next_supported_language(): void
    {
        // French is unsupported, so the next best (en) must win.
        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9,en;q=0.5',
        ]);

        $this->dispatch($request);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_hyphen_and_case_variants_are_normalised(): void
    {
        foreach (['zh-CN', 'zh_cn', 'ZH_CN', 'zh-cn'] as $value) {
            $this->app->setLocale('en');

            $request = Request::create('/api/x', 'GET', [], [], [], [
                'HTTP_ACCEPT_LANGUAGE' => $value,
            ]);

            $this->dispatch($request);

            $this->assertSame('zh_CN', $this->app->getLocale(), "Failed for: {$value}");
        }
    }

    public function test_explicit_lang_parameter_overrides_the_header(): void
    {
        $this->app['config']->set('api.localization.source', 'mixed');
        $this->app['config']->set('api.localization.param', 'lang');

        $request = Request::create('/api/x', 'GET', ['lang' => 'en'], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);

        $this->dispatch($request);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_explicit_header_source_is_respected(): void
    {
        $this->app['config']->set('api.localization.source', 'header');
        $this->app['config']->set('api.localization.header', 'X-Locale');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_X_LOCALE' => 'zh_CN',
        ]);

        $this->dispatch($request);

        $this->assertSame('zh_CN', $this->app->getLocale());
    }

    public function test_unsupported_locale_keeps_the_default_and_does_not_throw(): void
    {
        $this->app->setLocale('en');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR',
        ]);

        $this->dispatch($request);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_no_locale_hint_keeps_the_default(): void
    {
        $this->app->setLocale('zh_CN');

        // Request::create() defaults Accept-Language to en-us, so clear it to
        // simulate a request carrying no locale hint at all.
        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => '',
        ]);

        $this->dispatch($request);

        $this->assertSame('zh_CN', $this->app->getLocale());
    }

    public function test_disabled_negotiation_is_a_noop(): void
    {
        $this->app['config']->set('api.localization.negotiate', false);
        $this->app->setLocale('en');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);

        $this->dispatch($request);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_empty_supported_locales_is_a_noop(): void
    {
        $this->app['config']->set('api.localization.supported_locales', []);
        $this->app->setLocale('en');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);

        $this->dispatch($request);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_region_locale_matches_bare_language_prefix(): void
    {
        // Only `zh` is whitelisted; `zh-CN` must resolve to it.
        $this->app['config']->set('api.localization.supported_locales', ['zh']);

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);

        $this->dispatch($request);

        $this->assertSame('zh', $this->app->getLocale());
    }

    public function test_terminate_restores_the_previous_locale_after_a_switch(): void
    {
        $this->app->setLocale('en');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);

        $middleware = $this->middleware();
        $middleware->handle($request, fn () => null);

        $this->assertSame('zh_CN', $this->app->getLocale());

        $middleware->terminate($request, null);

        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_terminate_is_a_noop_when_no_switch_happened(): void
    {
        $this->app->setLocale('zh_CN');

        $request = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR', // unsupported -> no switch
        ]);

        $middleware = $this->middleware();
        $middleware->handle($request, fn () => null);
        $middleware->terminate($request, null);

        $this->assertSame('zh_CN', $this->app->getLocale());
    }

    public function test_switched_state_does_not_leak_between_requests(): void
    {
        $middleware = $this->middleware();

        // Request 1 switches to zh_CN.
        $first = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'zh-CN',
        ]);
        $middleware->handle($first, fn () => null);
        $this->assertSame('zh_CN', $this->app->getLocale());

        // Request 2 carries an unsupported locale, so nothing switches; the
        // stale "switched" flag must have been reset, and terminate must not
        // restore a bogus value.
        $this->app->setLocale('en');
        $second = Request::create('/api/x', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR',
        ]);
        $middleware->handle($second, fn () => null);
        $this->assertSame('en', $this->app->getLocale());

        $middleware->terminate($second, null);
        $this->assertSame('en', $this->app->getLocale());
    }
}
