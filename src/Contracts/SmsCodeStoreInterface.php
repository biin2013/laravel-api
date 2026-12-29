<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Auth\ValueObjects\SmsCodeRecord;

/**
 * Storage backend for SMS verification codes.
 *
 * Implementations persist and retrieve SmsCodeRecord DTOs keyed by the public
 * serial. The default binding is chosen by `api.auth.sms.driver` (database or
 * cache); host applications may bind their own implementation for other
 * backends.
 */
interface SmsCodeStoreInterface
{
    /**
     * Persist a new code record.
     */
    public function put(SmsCodeRecord $record): void;

    /**
     * Retrieve a record by its serial, or null when absent.
     */
    public function get(string $serial): ?SmsCodeRecord;

    /**
     * Mark the record as consumed (single-use enforcement).
     */
    public function markConsumed(string $serial): void;

    /**
     * Remove a record (e.g. after a failed send).
     */
    public function delete(string $serial): void;

    /**
     * The most recent (unconsumed) record for a phone+purpose, used for the
     * resend cooldown check.
     */
    public function latestFor(string $phone, ?string $purpose): ?SmsCodeRecord;
}
