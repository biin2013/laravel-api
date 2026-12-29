<?php

namespace Biin2013\LaravelApi\Auth\Stores;

use Biin2013\LaravelApi\Auth\ValueObjects\WechatQrTicket;
use Biin2013\LaravelApi\Contracts\WechatQrStoreInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Carbon;

/**
 * Cache-backed WeChat QR ticket store.
 *
 * Stores tickets in Laravel's cache with a TTL derived from the ticket
 * lifetime. Best suited for single-node or shared-cache deployments that do
 * not need durable, auditable records.
 */
class CacheWechatQrStore implements WechatQrStoreInterface
{
    public function __construct(
        protected CacheRepository $cache,
    ) {
    }

    public function put(WechatQrTicket $ticket): void
    {
        $this->cache->put($this->ticketKey($ticket->sceneId), $ticket, $this->ttl($ticket->expiresAt));
    }

    public function get(string $sceneId): ?WechatQrTicket
    {
        $ticket = $this->cache->get($this->ticketKey($sceneId));

        return $ticket instanceof WechatQrTicket ? $ticket : null;
    }

    public function update(string $sceneId, string $status, ?string $openId = null): ?WechatQrTicket
    {
        $ticket = $this->get($sceneId);
        if ($ticket === null) {
            return null;
        }

        $updated = new WechatQrTicket(
            sceneId: $ticket->sceneId,
            status: $status,
            openId: $openId ?? $ticket->openId,
            expiresAt: $ticket->expiresAt,
            confirmedAt: $status === WechatQrTicket::STATUS_CONFIRMED ? Carbon::now() : $ticket->confirmedAt,
            createdAt: $ticket->createdAt,
        );

        $this->cache->put($this->ticketKey($sceneId), $updated, $this->ttl($ticket->expiresAt));

        return $updated;
    }

    public function delete(string $sceneId): void
    {
        $this->cache->forget($this->ticketKey($sceneId));
    }

    protected function ticketKey(string $sceneId): string
    {
        return $this->prefix() . ':' . $sceneId;
    }

    protected function prefix(): string
    {
        return (string) config('api.auth.wechat_qr.cache_prefix', 'wechat_qr_ticket');
    }

    protected function ttl(?Carbon $expiresAt): \DateInterval|int
    {
        if ($expiresAt === null) {
            return 600;
        }

        // Keep the ticket slightly past its expiry so expired checks still
        // report correctly, then let the cache evict it.
        return max(60, $expiresAt->diffInSeconds(now()) + 60);
    }
}
