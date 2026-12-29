<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Auth\ValueObjects\WechatQrTicket;

/**
 * Storage backend for WeChat QR login tickets.
 *
 * Implementations persist and retrieve WechatQrTicket DTOs keyed by the public
 * scene id. The default binding is chosen by `api.auth.wechat_qr.driver`
 * (database or cache); host applications may bind their own implementation for
 * other backends.
 */
interface WechatQrStoreInterface
{
    /**
     * Persist a new ticket.
     */
    public function put(WechatQrTicket $ticket): void;

    /**
     * Retrieve a ticket by its scene id, or null when absent.
     */
    public function get(string $sceneId): ?WechatQrTicket;

    /**
     * Update the status (and optionally the openid / confirmed timestamp) of a
     * ticket. Returns the updated ticket, or null when it no longer exists.
     */
    public function update(string $sceneId, string $status, ?string $openId = null): ?WechatQrTicket;

    /**
     * Remove a ticket (e.g. after a failed QR creation or after consumption).
     */
    public function delete(string $sceneId): void;
}
