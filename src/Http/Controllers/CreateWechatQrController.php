<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Services\WechatQrService;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Request;

/**
 * POST /auth/wechat/qr — create a WeChat QR login ticket.
 *
 * Delegates to WechatQrService, which generates a scene id, persists the
 * ticket and asks WeChat for the QR content. The client displays the returned
 * URL (or image) and later exchanges the scene id for a token.
 */
class CreateWechatQrController extends ApiController
{
    public function __construct(
        protected WechatQrService $qr,
    ) {
    }

    public function handle(Request $request): ApiResponse
    {
        $result = $this->qr->create();

        return $this->success($result, 'api::messages.wechat_qr_created');
    }
}
