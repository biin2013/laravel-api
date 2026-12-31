<?php

namespace Biin2013\LaravelApi\Support;

use Biin2013\LaravelApi\Concerns\UseInvalidatesCache;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Base class for cached collections of rarely-updated tables (config, units,
 * dictionaries, ...).
 *
 * A subclass declares every cache key it owns in a single constant array:
 *
 * ```php
 * final class UnitCache extends BaseCache
 * {
 *     public const CACHE_KEYS = [
 *         'all'    => 'all_units',
 *         'active' => 'active_units',
 *     ];
 * }
 * ```
 *
 * The full cache key is built automatically as:
 *
 *      {namespace}_{class-token}_{key-name}
 *
 * - `namespace` comes from `config('api.cache.namespace')` and isolates this
 *   package's keys from the rest of the application.
 * - `class-token` is derived from the subclass FQCN (lowercased, with the
 *   configured root namespace stripped and `\` replaced by `_`), so two
 *   subclasses can never collide. No registry or runtime uniqueness check is
 *   required.
 *
 * Subclasses call get()/put()/remember()/forget() with the *key name* only —
 * the prefix is always applied by this class. flush() forgets every key
 * declared in CACHE_KEYS. A model usually attaches {@see UseInvalidatesCache} so
 * any insert/update/delete invalidates the cache automatically.
 */
abstract class BaseCache
{
    /**
     * Cache key names owned by this class. Keys are semantic names, values are
     * the key-name suffix (no namespace, no class token). Every key the class
     * stores must be listed here so flush() can clear it.
     *
     * @var array<string, string>
     */
    public const CACHE_KEYS = [];

    /**
     * Resolve the configured cache store.
     */
    protected function store(): \Illuminate\Contracts\Cache\Repository
    {
        $store = config('api.cache.store');

        return is_string($store) && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }

    /**
     * Whether caching is enabled. When disabled every operation becomes a
     * no-op (or, for remember(), just runs the resolver), which is handy for
     * local development and debugging.
     */
    protected function enabled(): bool
    {
        return (bool) config('api.cache.enabled', true);
    }

    /**
     * The unique token identifying this subclass inside the namespace,
     * derived from its fully-qualified class name.
     *
     * The configured `root_model` namespace (default empty) is stripped, and
     * the remainder is lowercased with `\` replaced by `_`. Uniqueness is
     * guaranteed by the FQCN itself, so no registry or runtime check is needed.
     */
    public function classToken(): string
    {
        $root = trim((string) config('api.cache.root_model', ''), '\\');
        $class = static::class;

        if ($root !== '' && Str::startsWith($class, $root . '\\')) {
            $class = Str::after($class, $root . '\\');
        }

        return strtolower(str_replace('\\', '_', $class));
    }

    /**
     * The namespace shared by every cache key in this package.
     */
    public function namespace(): string
    {
        return trim((string) config('api.cache.namespace', ''), '_');
    }

    /**
     * Build the full cache key for a key name.
     */
    public function key(string $name): string
    {
        return implode('_', array_filter([
            $this->namespace(),
            $this->classToken(),
            $name,
        ], fn ($segment) => $segment !== ''));
    }

    /**
     * Retrieve a cached value by key name.
     */
    public function get(string $name, mixed $default = null): mixed
    {
        if (!$this->enabled()) {
            return $default;
        }

        return $this->store()->get($this->key($name), $default);
    }

    /**
     * Store a value by key name.
     */
    public function put(string $name, mixed $value, ?int $ttl = null): mixed
    {
        if (!$this->enabled()) {
            return $value;
        }

        $ttl ??= $this->defaultTtl();

        if ($ttl === null) {
            $this->store()->forever($this->key($name), $value);
        } else {
            $this->store()->put($this->key($name), $value, $ttl);
        }

        return $value;
    }

    /**
     * Retrieve a cached value by key name, resolving and storing it when absent.
     */
    public function remember(string $name, callable $resolver, ?int $ttl = null): mixed
    {
        if (!$this->enabled()) {
            return $resolver();
        }

        $key = $this->key($name);

        $ttl ??= $this->defaultTtl();

        /** @var Closure(): mixed $closure */
        $closure = $resolver instanceof Closure ? $resolver : Closure::fromCallable($resolver);

        if ($ttl === null) {
            return $this->store()->rememberForever($key, $closure);
        }

        return $this->store()->remember($key, $ttl, $closure);
    }

    /**
     * Forget a single cached key by name.
     *
     * Unlike get()/put()/remember(), clearing always runs regardless of the
     * `enabled` switch, so stale keys can still be removed after caching has
     * been turned off.
     */
    public function forget(string $name): bool
    {
        return $this->store()->forget($this->key($name));
    }

    /**
     * Forget every key declared in CACHE_KEYS.
     *
     * Unlike get()/put()/remember(), clearing always runs regardless of the
     * `enabled` switch, so stale keys can still be removed after caching has
     * been turned off.
     *
     * @return int The number of keys that were removed.
     */
    public function flush(): int
    {
        $removed = 0;

        foreach (static::CACHE_KEYS as $name) {
            if ($this->store()->forget($this->key($name))) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * The default TTL in seconds, or null for "forever".
     */
    protected function defaultTtl(): ?int
    {
        $ttl = config('api.cache.default_ttl');

        return is_int($ttl) ? $ttl : null;
    }
}
