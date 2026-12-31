<?php

namespace Biin2013\LaravelApi\Auth\Services;

use Biin2013\LaravelApi\Auth\ValueObjects\WechatQrTicket;
use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;
use Biin2013\LaravelApi\Contracts\WechatQrStoreInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Coordinates WeChat QR login: ticket generation, status lifecycle, expiry
 * and (delegated) platform interaction.
 *
 * The ticket is addressed by a public `sceneId` returned to the client and
 * embedded in the QR code. The actual QR creation and scan resolution are
 * delegated to a WechatQrProviderInterface implementation bound by the host
 * application (e.g. one wrapping overtrue/wechat). Persistence is delegated to
 * a WechatQrStoreInterface implementation selected by api.auth.wechat_qr.driver
 * (database or cache).
 */
class WechatQrService
{
    public function __construct(
        protected WechatQrProviderInterface $provider,
        protected WechatQrStoreInterface $store,
        protected Repository $config,
    ) {
    }

    /**
     * Create a fresh QR login ticket and ask WeChat for the QR content.
     *
     * @return array{scene_id: string, url: string, expires_in: int}
     *
     * @throws ApiException when the platform call fails.
     */
    public function create(): array
    {
        $sceneId = $this->generateSceneId();
        $ttl = max(1, (int) $this->config->get('api.auth.wechat_qr.ttl', 300));
        $expiresAt = Carbon::now()->addSeconds($ttl);

        $ticket = new WechatQrTicket(
            sceneId: $sceneId,
            status: WechatQrTicket::STATUS_PENDING,
            expiresAt: $expiresAt,
            createdAt: Carbon::now(),
        );

        $this->store->put($ticket);

        try {
            $qr = $this->provider->createQr($sceneId, $ttl);
        } catch (\Throwable $e) {
            $this->store->delete($sceneId);
            throw $e;
        }

        return [
            'scene_id' => $sceneId,
            'url' => (string) $qr['url'],
            'expires_in' => (int) $qr['expires_in'],
        ];
    }

    /**
     * Query the scan status of a ticket, syncing it from WeChat first.
     *
     * @return array{scene_id: string, status: string, openid?: string}
     *
     * @throws ApiException when the ticket is unknown or expired.
     */
    public function status(string $sceneId): array
    {
        $ticket = $this->store->get($sceneId);

        if ($ticket === null) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.wechat_qr_invalid'
            );
        }

        if ($ticket->isExpired()) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.wechat_qr_expired'
            );
        }

        // Once confirmed the result is final; short-circuit without a platform
        // round-trip.
        if ($ticket->isConfirmed()) {
            return $this->statusPayload($ticket);
        }

        $resolved = $this->provider->resolve($sceneId);
        $status = $this->normalizeStatus($resolved['status']);
        $openId = $resolved['openid'] ?? null;

        if ($status !== $ticket->status || ($openId !== null && $openId !== $ticket->openId)) {
            $ticket = $this->store->update($sceneId, $status, $openId) ?? $ticket;
        }

        return $this->statusPayload($ticket);
    }

    /**
     * Resolve the confirmed openid for a ticket, requiring a prior confirmation.
     *
     * @return string The WeChat openid.
     *
     * @throws ApiException when the ticket is unknown, expired, or not yet
     *                      confirmed by the user.
     */
    public function resolveOpenId(string $sceneId): string
    {
        // Sync from WeChat first so a just-completed scan is honoured even when
        // the client exchanges the ticket without polling status beforehand.
        $this->status($sceneId);

        $ticket = $this->store->get($sceneId);

        if ($ticket === null) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.wechat_qr_invalid'
            );
        }

        if (!$ticket->isConfirmed()) {
            throw ApiException::of(
                HttpStatus::UNPROCESSABLE_ENTITY,
                message: 'api::messages.wechat_qr_not_confirmed'
            );
        }

        return (string) $ticket->openId;
    }

    /**
     * @return array<string, mixed>
     */
    protected function statusPayload(WechatQrTicket $ticket): array
    {
        $payload = [
            'scene_id' => $ticket->sceneId,
            'status' => $ticket->status,
        ];

        if ($ticket->openId !== null) {
            $payload['openid'] = $ticket->openId;
        }

        return $payload;
    }

    protected function normalizeStatus(string $status): string
    {
        return match ($status) {
            WechatQrTicket::STATUS_SCANNED => WechatQrTicket::STATUS_SCANNED,
            WechatQrTicket::STATUS_CONFIRMED => WechatQrTicket::STATUS_CONFIRMED,
            default => WechatQrTicket::STATUS_PENDING,
        };
    }

    protected function generateSceneId(): string
    {
        return Str::uuid()->toString();
    }
}
