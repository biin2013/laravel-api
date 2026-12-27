<?php

namespace Biin2013\LaravelApi\Contracts;

/**
 * Abstraction over the WeChat platform interactions required for QR login.
 *
 * The core package never talks to WeChat directly. It manages the ticket
 * lifecycle (generation, status, expiry) and delegates two platform calls to
 * an implementation of this interface bound by the host application:
 *
 *  - createQr()  — ask WeChat for a temporary QR code (ticket) to display.
 *  - resolve()   — ask WeChat whether the ticket has been scanned and, once
 *                  confirmed, retrieve the user's openid.
 *
 * A typical implementation wraps overtrue/wechat (easywechat) or a provider
 * SDK. Implementations should throw a RuntimeException (or an ApiException
 * carrying a business code) on failure so callers can surface a localized
 * error.
 */
interface WechatQrProviderInterface
{
    /**
     * Create a QR login ticket on the WeChat platform.
     *
     * @param string $sceneId The locally generated scene identifier to embed.
     * @param int    $expiresIn Seconds until the QR code expires.
     *
     * @return array{url: string, expires_in: int} The QR content URL (or
     *         base64 image) and its lifetime in seconds.
     */
    public function createQr(string $sceneId, int $expiresIn): array;

    /**
     * Resolve the scan state of a ticket from WeChat.
     *
     * @return array{status: string, openid?: string} `status` is one of
     *         'pending' / 'scanned' / 'confirmed'; `openid` is present when
     *         the user has confirmed.
     */
    public function resolve(string $sceneId): array;
}
