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
    }
}
