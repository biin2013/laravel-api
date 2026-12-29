<?php

namespace Biin2013\LaravelApi\Auth\Services;

use Biin2013\LaravelApi\Auth\ValueObjects\SmsCodeRecord;
use Biin2013\LaravelApi\Contracts\SmsCodeStoreInterface;
use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Coordinates SMS verification codes: generation, hashing, persistence,
 * throttling, verification and (delegated) delivery.
 *
 * The plaintext code exists only during generation and delivery; at rest it is
 * stored as a one-way hash. Each send returns a public `serial` that the client
 * must present (together with the code) to verify — so codes are never looked
 * up by phone alone. Persistence is delegated to an SmsCodeStoreInterface
 * implementation selected by api.auth.sms.driver (database or cache).
 */
class SmsCodeService
{
    public function __construct(
        protected SmsSenderInterface $sender,
        protected SmsCodeStoreInterface $store,
        protected Repository $config,
    ) {
    }

    /**
     * Generate and send a fresh code for the given phone.
     *
     * Throws ApiException when a resend was requested too soon.
     *
     * @return array{serial: string, expires_in: int} Public serial + lifetime.
     *
     * @throws ApiException
     */
    public function send(string $phone, ?string $purpose = null): array
    {
        $purpose = $this->normalizePurpose($purpose);
        $cooldown = max(0, (int) $this->config->get('api.auth.sms.cooldown', 60));

        $latest = $this->store->latestFor($phone, $purpose);
        if ($latest !== null && $cooldown > 0) {
            $nextAt = $latest->createdAt?->addSeconds($cooldown);
            if ($nextAt !== null && $nextAt->isFuture()) {
                throw ApiException::of(
                    HttpStatus::TOO_MANY_REQUESTS,
                    ['retry_after' => max(0, $nextAt->diffInSeconds(now()))],
                    'api::messages.sms_code_too_soon'
                );
            }
        }

        $code = $this->generate();
        $serial = $this->generateSerial();
        $ttl = max(1, (int) $this->config->get('api.auth.sms.ttl', 5));

        $record = new SmsCodeRecord(
            serial: $serial,
            phone: $phone,
            codeHash: SmsCodeRecord::hash($code),
            purpose: $purpose,
            expiresAt: Carbon::now()->addMinutes($ttl),
            createdAt: Carbon::now(),
        );

        $this->store->put($record);

        try {
            $this->sender->send($phone, $code);
        } catch (\Throwable $e) {
            // Delivery failed: remove the stored record so the number can be
            // retried without a stale code, then rethrow.
            $this->store->delete($serial);
            throw $e;
        }

        return ['serial' => $serial, 'expires_in' => $ttl * 60];
    }

    /**
     * Verify a code against a serial, consuming the record on success.
     *
     * @return SmsCodeRecord The verified record.
     *
     * @throws ApiException when the serial is unknown or the code invalid,
     *                      expired or already consumed.
     */
    public function verify(string $serial, string $code, ?string $phone = null): SmsCodeRecord
    {
        $record = $this->store->get($serial);

        if ($record === null) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.sms_code_invalid'
            );
        }

        if ($phone !== null && !hash_equals($record->phone, $phone)) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.sms_code_invalid'
            );
        }

        if (!$record->verify($code)) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.sms_code_invalid'
            );
        }

        if ($record->isExpired()) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.sms_code_expired'
            );
        }

        if ($record->isConsumed()) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.sms_code_invalid'
            );
        }

        $this->store->markConsumed($serial);

        return $record;
    }

    protected function normalizePurpose(?string $purpose): ?string
    {
        if ($purpose !== null && trim($purpose) !== '') {
            return $purpose;
        }

        $default = $this->config->get('api.auth.sms.purpose', 'login');

        return is_string($default) && trim($default) !== '' ? $default : null;
    }

    protected function generate(): string
    {
        $length = max(4, (int) $this->config->get('api.auth.sms.length', 6));
        $numeric = (bool) $this->config->get('api.auth.sms.numeric', true);

        if ($numeric) {
            $min = 10 ** ($length - 1);
            $max = 10 ** $length - 1;

            return (string) random_int($min, $max);
        }

        return Str::upper(Str::random($length));
    }

    protected function generateSerial(): string
    {
        return Str::uuid()->toString();
    }
}
