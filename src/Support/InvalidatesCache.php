<?php

namespace Biin2013\LaravelApi\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Invalidates a model's cache automatically on insert/update/delete.
 *
 * Attach it to an Eloquent model together with a CACHE_CLASS constant naming
 * the {@see BaseCache} subclass that owns the cache:
 *
 * ```php
 * class Unit extends Model
 * {
 *     use InvalidatesCache;
 *
 *     protected const CACHE_CLASS = UnitCache::class;
 * }
 * ```
 *
 * Every saved/created/updated/deleted event flushes that cache class in full,
 * so business code never has to invalidate manually. Reads are still explicit:
 * the calling module fetches through the BaseCache subclass.
 *
 * When the model is not actually backed by Eloquent (unit tests, in-memory
 * models), this trait is inert — it only hooks model events if they are
 * available.
 */
trait InvalidatesCache
{
    /**
     * Boot the trait: hook the model events that should invalidate the cache.
     */
    protected static function bootInvalidatesCache(): void
    {
        static::saved(fn ($model) => $model->flushCache());
        static::deleted(fn ($model) => $model->flushCache());
    }

    /**
     * Flush the cache class declared by this model (if any).
     */
    protected function flushCache(): void
    {
        $class = static::cacheClass();

        if ($class === null) {
            return;
        }

        app($class)->flush();
    }

    /**
     * The BaseCache subclass to invalidate, declared via CACHE_CLASS.
     */
    public static function cacheClass(): ?string
    {
        $class = defined('static::CACHE_CLASS') ? static::CACHE_CLASS : null;

        return is_string($class) && $class !== '' ? $class : null;
    }
}
