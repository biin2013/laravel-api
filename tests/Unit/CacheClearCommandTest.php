<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Support\BaseCache;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

class CacheClearCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config(['api.cache.root_model' => 'Biin2013\\LaravelApi\\Tests\\Unit']);
    }

    public function test_flushes_all_declared_keys_of_a_class(): void
    {
        (new ClearableCacheStub())->put('all_units', ['a']);
        (new ClearableCacheStub())->put('active_units', ['b']);

        $this->artisan('api:cache-clear', ['class' => ClearableCacheStub::class])
            ->expectsOutputToContain('Cleared [Biin2013\LaravelApi\Tests\Unit\ClearableCacheStub]: 2 key(s).')
            ->assertSuccessful();

        $this->assertNull((new ClearableCacheStub())->get('all_units'));
        $this->assertNull((new ClearableCacheStub())->get('active_units'));
    }

    public function test_forgets_a_single_declared_key(): void
    {
        (new ClearableCacheStub())->put('all_units', ['a']);
        (new ClearableCacheStub())->put('active_units', ['b']);

        $this->artisan('api:cache-clear', [
            'class' => ClearableCacheStub::class,
            '--key' => 'all_units',
        ])
            ->expectsOutputToContain('Cleared key [all_units] of [Biin2013\LaravelApi\Tests\Unit\ClearableCacheStub].')
            ->assertSuccessful();

        $this->assertNull((new ClearableCacheStub())->get('all_units'));
        $this->assertSame(['b'], (new ClearableCacheStub())->get('active_units'));
    }

    public function test_rejects_a_key_not_declared_in_cache_keys(): void
    {
        $this->artisan('api:cache-clear', [
            'class' => ClearableCacheStub::class,
            '--key' => 'undeclared_key',
        ])
            ->expectsOutputToContain('is not declared')
            ->assertFailed();
    }

    public function test_rejects_a_non_existent_class(): void
    {
        $this->artisan('api:cache-clear', ['class' => 'App\\Does\\Not\\Exist'])
            ->expectsOutputToContain('does not exist')
            ->assertFailed();
    }

    public function test_rejects_a_class_that_is_not_a_base_cache(): void
    {
        $this->artisan('api:cache-clear', ['class' => \stdClass::class])
            ->expectsOutputToContain('is not a')
            ->assertFailed();
    }

    public function test_clear_ignores_the_enabled_switch(): void
    {
        // Seed while enabled, then disable before clearing.
        config(['api.cache.enabled' => true]);
        (new ClearableCacheStub())->put('all_units', ['a']);

        config(['api.cache.enabled' => false]);
        $this->artisan('api:cache-clear', ['class' => ClearableCacheStub::class])
            ->expectsOutputToContain('Cleared [Biin2013\LaravelApi\Tests\Unit\ClearableCacheStub]: 1 key(s).')
            ->assertSuccessful();

        config(['api.cache.enabled' => true]);
        $this->assertNull((new ClearableCacheStub())->get('all_units'));
    }
}

class ClearableCacheStub extends BaseCache
{
    public const CACHE_KEYS = [
        'all'    => 'all_units',
        'active' => 'active_units',
    ];
}
