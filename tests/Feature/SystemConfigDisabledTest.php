<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Tests\TestCase;

class SystemConfigDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.system_config.enabled', false);
    }

    public function test_endpoint_is_not_registered_when_disabled(): void
    {
        // The unified handler maps the missing route to the standard 404
        // envelope (HTTP 200 with code 404) instead of a plain HTTP 404.
        $this->getJson('/system/config')
            ->assertOk()
            ->assertJson(['code' => 404]);
    }
}
