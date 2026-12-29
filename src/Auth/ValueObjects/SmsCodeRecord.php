<?php

namespace Biin2013\LaravelApi\Auth\ValueObjects;

use Illuminate\Support\Carbon;

/**
 * Immutable value object describing a persisted SMS verification code.
 *
 * Storage backends exchange this DTO rather than the Eloquent model, so the
 * service layer stays independent of the chosen driver. The plaintext code is
 * never stored: `codeHash` carries a one-way hash for constant-time
 * comparison, and `serial` is the public identifier returned to the client.
 */
class SmsCodeRecord
{
    public function __construct(
        public readonly string $serial,
        public readonly string $phone,
        public readonly string $codeHash,
        public readonly ?string $purpose,
        public readonly Carbon $expiresAt,
        public readonly ?Carbon $consumedAt = null,
        public readonly ?Carbon $createdAt = null,
    ) {
    }

    public function isExpired(?Carbon $now = null): bool
    {
        return $this->expiresAt->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumedAt !== null;
    }

    public function verify(string $code): bool
    {
        return hash_equals($this->codeHash, self::hash($code));
    }

    public static function hash(string $code, string $algo = 'sha256'): string
    {
        return hash($algo, $code);
    }
}
