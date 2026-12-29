<?php

namespace Biin2013\LaravelApi\Auth\Stores;

use Biin2013\LaravelApi\Auth\ValueObjects\SmsCodeRecord;
use Biin2013\LaravelApi\Contracts\SmsCodeStoreInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Carbon;

/**
 * Cache-backed SMS code store.
 *
 * Stores code records in Laravel's cache with a TTL derived from the code
 * lifetime. A per-(phone, purpose) index points at the latest serial to
 * support the resend cooldown. Best suited for single-node or shared-cache
 * deployments that do not need durable, auditable records.
 */
class CacheSmsCodeStore implements SmsCodeStoreInterface
{
    public function __construct(
        protected CacheRepository $cache,
    ) {
    }

    public function put(SmsCodeRecord $record): void
    {
        $this->cache->put($this->recordKey($record->serial), $record, $this->ttl($record->expiresAt));

        $this->cache->put($this->latestKey($record->phone, $record->purpose), $record->serial, $this->ttl($record->expiresAt));
    }

    public function get(string $serial): ?SmsCodeRecord
    {
        $record = $this->cache->get($this->recordKey($serial));

        return $record instanceof SmsCodeRecord ? $record : null;
    }

    public function markConsumed(string $serial): void
    {
        $record = $this->get($serial);
        if ($record === null || $record->isConsumed()) {
            return;
        }

        $updated = new SmsCodeRecord(
            serial: $record->serial,
            phone: $record->phone,
            codeHash: $record->codeHash,
            purpose: $record->purpose,
            expiresAt: $record->expiresAt,
            consumedAt: Carbon::now(),
            createdAt: $record->createdAt,
        );

        $this->cache->put($this->recordKey($serial), $updated, $this->ttl($record->expiresAt));
    }

    public function delete(string $serial): void
    {
        $this->cache->forget($this->recordKey($serial));
    }

    public function latestFor(string $phone, ?string $purpose): ?SmsCodeRecord
    {
        $serial = $this->cache->get($this->latestKey($phone, $purpose));

        if (!is_string($serial)) {
            return null;
        }

        return $this->get($serial);
    }

    protected function recordKey(string $serial): string
    {
        return $this->prefix() . ':' . $serial;
    }

    protected function latestKey(string $phone, ?string $purpose): string
    {
        return $this->prefix() . ':latest:' . $phone . ':' . ($purpose ?? '');
    }

    protected function prefix(): string
    {
        return (string) config('api.auth.sms.cache_prefix', 'sms_code');
    }

    protected function ttl(Carbon $expiresAt): \DateInterval|int
    {
        // Keep the record slightly past its expiry so expired checks still
        // report correctly, then let the cache evict it.
        return max(60, $expiresAt->diffInSeconds(now()) + 60);
    }
}
