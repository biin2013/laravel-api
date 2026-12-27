<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Request;

/**
 * GET /system/config — expose public system configuration flags.
 *
 * Returns a small, forward-compatible set of boolean switches the client can
 * read before attempting a login, so it can render or hide login methods
 * without guessing. Currently exposes whether SMS verification-code login and
 * WeChat QR login are enabled.
 */
class SystemConfigController extends ApiController
{
    public function handle(Request $request): ApiResponse
    {
        return $this->success([
            'sms_login_enabled' => (bool) config('api.auth.sms.enabled', false),
            'wechat_qr_login_enabled' => (bool) config('api.auth.wechat_qr.enabled', false),
        ], 'api::messages.system_config');
    }
}
