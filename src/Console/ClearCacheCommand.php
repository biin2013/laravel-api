<?php

namespace Biin2013\LaravelApi\Console;

use Biin2013\LaravelApi\Support\BaseCache;
use Illuminate\Console\Command;

/**
 * Clears the cache of a single BaseCache subclass.
 *
 * - `php artisan api:cache:clear App\Caches\UnitCache` flushes every key
 *   declared in that class's `CACHE_KEYS` constant (via `flush()`).
 * - `php artisan api:cache:clear App\Caches\UnitCache --key=all_units`
 *   forgets just that one key (via `forget()`).
 *
 * The key name passed to `--key` is the semantic name as declared in
 * `CACHE_KEYS` (its values), never the fully-prefixed key. The
 * `api.cache.enabled` master switch is ignored on purpose: clearing must
 * still work when caching has been turned off (e.g. to remove leftover keys).
 */
class ClearCacheCommand extends Command
{
    protected $signature = 'api:cache:clear
                            {class : Fully qualified name of the BaseCache subclass to clear}
                            {--key= : Clear a single cache key instead of the whole class}';

    protected $description = 'Clear the cache of a BaseCache subclass (all keys or a single key)';

    public function handle(): int
    {
        $class = ltrim((string) $this->argument('class'), '\\');

        if ($class === '') {
            $this->error('The cache class must not be empty.');

            return self::FAILURE;
        }

        if (!class_exists($class)) {
            $this->error(sprintf('Class [%s] does not exist.', $class));

            return self::FAILURE;
        }

        if (!is_subclass_of($class, BaseCache::class)) {
            $this->error(sprintf('Class [%s] is not a %s subclass.', $class, BaseCache::class));

            return self::FAILURE;
        }

        /** @var BaseCache $cache */
        $cache = app($class);

        $key = $this->option('key');

        if ($key !== null && $key !== '') {
            return $this->forgetKey($cache, $class, $key);
        }

        return $this->flushClass($cache, $class);
    }

    /**
     * Forget a single key declared by the cache class.
     */
    protected function forgetKey(BaseCache $cache, string $class, string $key): int
    {
        if (!in_array($key, static::declaredKeys($cache), true)) {
            $this->error(sprintf('Key [%s] is not declared in [%s]::CACHE_KEYS.', $key, $class));

            return self::FAILURE;
        }

        $cache->forget($key);

        $this->info(sprintf('Cleared key [%s] of [%s].', $key, $class));

        return self::SUCCESS;
    }

    /**
     * Flush every key declared by the cache class.
     */
    protected function flushClass(BaseCache $cache, string $class): int
    {
        $removed = $cache->flush();

        $this->info(sprintf('Cleared [%s]: %d key(s).', $class, $removed));

        return self::SUCCESS;
    }

    /**
     * The key names (CACHE_KEYS values) declared by a cache class.
     *
     * @return list<string>
     */
    protected static function declaredKeys(BaseCache $cache): array
    {
        return array_values($cache::CACHE_KEYS);
    }
}
