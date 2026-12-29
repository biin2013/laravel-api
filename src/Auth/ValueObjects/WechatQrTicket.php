<?php

namespace Biin2013\LaravelApi\Auth\ValueObjects;

use Illuminate\Support\Carbon;

/**
 * Immutable value object describing a WeChat QR login ticket.
 *
 * Storage backends exchange this DTO rather than the Eloquent model, keeping
 * the service layer independent of the chosen driver. `sceneId` is the public
 * identifier returned to the client (embedded in the QR code); `openId` is
 * filled once WeChat reports the scan, and `status` tracks the scan lifecycle.
 *
 * The status is one of:
 *   - 'pending'   — QR generated, not yet scanned.
 *   - 'scanned'   — scanned on the phone, awaiting user confirmation.
 *   - 'confirmed' — user confirmed; openId is available for token exchange.
 */
class WechatQrTicket
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SCANNED = 'scanned';
    public const STATUS_CONFIRMED = 'confirmed';

    public function __construct(
        public readonly string $sceneId,
        public readonly string $status,
        public readonly ?string $openId = null,
        public readonly ?Carbon $expiresAt = null,
        public readonly ?Carbon $confirmedAt = null,
        public readonly ?Carbon $createdAt = null,
    ) {
    }

    public function isExpired(?Carbon $now = null): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED && $this->openId !== null;
    }
}
