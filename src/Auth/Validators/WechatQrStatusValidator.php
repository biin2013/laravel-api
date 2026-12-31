<?php

namespace Biin2013\LaravelApi\Auth\Validators;

use Biin2013\LaravelApi\Validation\ApiValidator;

/**
 * Validates input for POST /auth/wechat/qr/status.
 */
final class WechatQrStatusValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        return [
            'scene_id' => ['required', 'string'],
        ];
    }
}
