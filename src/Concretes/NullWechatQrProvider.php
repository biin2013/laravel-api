<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;
use LogicException;

/**
 * Placeholder WechatQrProviderInterface binding.
 *
 * The core package ships no WeChat SDK integration. This default implementation
 * fails loudly so that forgetting to bind a real provider is caught during
 * development rather than silently producing a broken QR login. Host
 * applications must rebind WechatQrProviderInterface to a provider-backed
 * implementation (e.g. one wrapping overtrue/wechat).
 */
class NullWechatQrProvider implements WechatQrProviderInterface
{
    public function createQr(string $sceneId, int $expiresIn): array
    {
        throw new LogicException(
            'No WeChat QR provider is configured. Bind '
            . WechatQrProviderInterface::class
            . ' to a provider-backed implementation to enable QR login.'
        );
    }

    public function resolve(string $sceneId): array
    {
        throw new LogicException(
            'No WeChat QR provider is configured. Bind '
            . WechatQrProviderInterface::class
            . ' to a provider-backed implementation to enable QR login.'
        );
    }
}
