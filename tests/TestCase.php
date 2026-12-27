<?php

namespace Biin2013\LaravelApi\Tests;

use Biin2013\LaravelApi\ApiServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ApiServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Resp' => \Biin2013\LaravelApi\Facades\Resp::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('api.auth.enabled', false);
        $app['config']->set('api.log.enabled', false);
        $app['config']->set('app.debug', true);

        // Per-request locale negotiation is opt-in per test: most feature tests
        // assert that the application locale directly drives the message
        // language, so the Accept-Language middleware must not override it.
        // SetLocaleTest and the dedicated feature test re-enable it explicitly.
        $app['config']->set('api.localization.negotiate', false);
    }
}
