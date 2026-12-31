<?php

namespace Biin2013\LaravelApi\Auth\Inputs;

use Biin2013\LaravelApi\Auth\Validators\WechatQrStatusValidator;
use Biin2013\LaravelApi\Contracts\InputContract;

/**
 * Validated input for polling a WeChat QR login ticket.
 */
final class WechatQrStatusInput implements InputContract
{
    public function __construct(
        public readonly string $sceneId,
    ) {
    }

    public static function validator(): string
    {
        return WechatQrStatusValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static(
            sceneId: (string) ($validated['scene_id'] ?? ''),
        );
    }
}
