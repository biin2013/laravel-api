<?php

namespace Biin2013\LaravelApi\Auth\Stores;

use Biin2013\LaravelApi\Auth\Models\SmsCode;
use Biin2013\LaravelApi\Auth\ValueObjects\SmsCodeRecord;
use Biin2013\LaravelApi\Contracts\SmsCodeStoreInterface;

/**
 * Database-backed SMS code store.
 *
 * Persists codes through the SmsCode Eloquent model (table configured by
 * api.auth.sms.table). Suitable when records must survive cache clears or be
 * shared across nodes without a shared cache.
 */
class DatabaseSmsCodeStore implements SmsCodeStoreInterface
{
    public function put(SmsCodeRecord $record): void
    {
        SmsCode::query()->create([
            'serial' => $record->serial,
            'phone' => $record->phone,
            'code_hash' => $record->codeHash,
            'purpose' => $record->purpose,
            'expires_at' => $record->expiresAt,
        ]);
    }

    public function get(string $serial): ?SmsCodeRecord
    {
        $model = SmsCode::query()->where('serial', $serial)->first();

        return $model ? $this->toRecord($model) : null;
    }

    public function markConsumed(string $serial): void
    {
        SmsCode::query()
            ->where('serial', $serial)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    public function delete(string $serial): void
    {
        SmsCode::query()->where('serial', $serial)->delete();
    }

    public function latestFor(string $phone, ?string $purpose): ?SmsCodeRecord
    {
        $model = SmsCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->orderByDesc('id')
            ->first();

        return $model ? $this->toRecord($model) : null;
    }

    protected function toRecord(SmsCode $model): SmsCodeRecord
    {
        return new SmsCodeRecord(
            serial: (string) $model->serial,
            phone: (string) $model->phone,
            codeHash: (string) $model->code_hash,
            purpose: $model->purpose,
            expiresAt: $model->expires_at,
            consumedAt: $model->consumed_at,
            createdAt: $model->created_at,
        );
    }
}
