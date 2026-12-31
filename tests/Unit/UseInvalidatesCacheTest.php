<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Support\BaseCache;
use Biin2013\LaravelApi\Concerns\UseInvalidatesCache;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class UseInvalidatesCacheTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Schema::create('cached_units', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('cached_units');

        parent::tearDown();
    }

    public function test_create_invalidates_the_cache(): void
    {
        $this->seedCache();

        CachedUnit::create(['name' => 'meter']);

        $this->assertCacheEmpty();
    }

    public function test_update_invalidates_the_cache(): void
    {
        $unit = CachedUnit::create(['name' => 'meter']);
        $this->seedCache();

        $unit->update(['name' => 'metre']);

        $this->assertCacheEmpty();
    }

    public function test_delete_invalidates_the_cache(): void
    {
        $unit = CachedUnit::create(['name' => 'meter']);
        $this->seedCache();

        $unit->delete();

        $this->assertCacheEmpty();
    }

    private function seedCache(): void
    {
        $cache = new CachedUnitCacheStub();
        $cache->put('all_units', ['seeded']);
    }

    private function assertCacheEmpty(): void
    {
        $cache = new CachedUnitCacheStub();

        $this->assertNull($cache->get('all_units'));
    }
}

class CachedUnit extends Model
{
    use UseInvalidatesCache;

    protected $table = 'cached_units';

    protected $guarded = [];

    protected const CACHE_CLASS = CachedUnitCacheStub::class;
}

class CachedUnitCacheStub extends BaseCache
{
    public const CACHE_KEYS = [
        'all' => 'all_units',
    ];
}
