<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Support\BaseCache;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

class BaseCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // Defaults inside the class are empty; set a root to get readable tokens.
        config(['api.cache.root_model' => 'Biin2013\\LaravelApi\\Tests\\Unit']);
    }

    public function test_class_token_is_lowercased_with_underscores(): void
    {
        $cache = new UnitCacheStub();

        $this->assertSame('unitcachestub', $cache->classToken());
    }

    public function test_key_is_built_with_namespace_and_class_token(): void
    {
        config(['api.cache.namespace' => 'laravel_api']);
        $cache = new UnitCacheStub();

        $this->assertSame('laravel_api_unitcachestub_all_units', $cache->key('all_units'));
    }

    public function test_empty_namespace_produces_no_leading_separator(): void
    {
        config(['api.cache.namespace' => '']);
        $cache = new UnitCacheStub();

        $this->assertSame('unitcachestub_all_units', $cache->key('all_units'));
    }

    public function test_class_token_is_unique_per_subclass(): void
    {
        $unit = new UnitCacheStub();
        $config = new ConfigCacheStub();

        $this->assertSame('unitcachestub', $unit->classToken());
        $this->assertSame('configcachestub', $config->classToken());
        $this->assertNotSame($unit->key('all'), $config->key('all'));
    }

    public function test_put_and_get_round_trip(): void
    {
        $cache = new UnitCacheStub();

        $cache->put('all_units', ['a', 'b']);

        $this->assertSame(['a', 'b'], $cache->get('all_units'));
    }

    public function test_remember_resolves_and_caches(): void
    {
        $cache = new UnitCacheStub();
        $calls = 0;

        $first = $cache->remember('all_units', function () use (&$calls) {
            $calls++;
            return 'resolved';
        });

        $second = $cache->remember('all_units', function () use (&$calls) {
            $calls++;
            return 'resolved-again';
        });

        $this->assertSame('resolved', $first);
        $this->assertSame('resolved', $second);
        $this->assertSame(1, $calls);
    }

    public function test_forget_removes_a_single_key(): void
    {
        $cache = new UnitCacheStub();

        $cache->put('all_units', ['a']);
        $cache->put('active_units', ['b']);

        $cache->forget('all_units');

        $this->assertNull($cache->get('all_units'));
        $this->assertSame(['b'], $cache->get('active_units'));
    }

    public function test_flush_removes_every_declared_key(): void
    {
        $cache = new UnitCacheStub();

        $cache->put('all_units', ['a']);
        $cache->put('active_units', ['b']);

        $removed = $cache->flush();

        $this->assertSame(2, $removed);
        $this->assertNull($cache->get('all_units'));
        $this->assertNull($cache->get('active_units'));
    }

    public function test_disabled_cache_bypasses_storage(): void
    {
        config(['api.cache.enabled' => false]);

        $cache = new UnitCacheStub();

        $cache->put('all_units', ['a']);

        $this->assertNull($cache->get('all_units'));
    }

    public function test_disabled_cache_still_runs_resolver(): void
    {
        config(['api.cache.enabled' => false]);

        $cache = new UnitCacheStub();

        $result = $cache->remember('all_units', fn () => 'fresh');

        $this->assertSame('fresh', $result);
        $this->assertNull($cache->get('all_units'));
    }
}

class UnitCacheStub extends BaseCache
{
    public const CACHE_KEYS = [
        'all'    => 'all_units',
        'active' => 'active_units',
    ];
}

class ConfigCacheStub extends BaseCache
{
    public const CACHE_KEYS = [
        'all' => 'all',
    ];
}
