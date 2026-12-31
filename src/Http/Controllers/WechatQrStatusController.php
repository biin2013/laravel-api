<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Inputs\WechatQrStatusInput;
use Biin2013\LaravelApi\Auth\Services\WechatQrService;
use Biin2013\LaravelApi\Response\ApiResponse;

/**
 * POST /auth/wechat/qr/status — poll the scan status of a QR login ticket.
 *
 * Input is validated by WechatQrStatusValidator through the controller
 * pipeline; the controller only forwards the validated DTO to WechatQrService.
 */
class WechatQrStatusController extends ApiController
{
    public function __construct(
        protected WechatQrService $qr,
    ) {
    }

    public function handle(WechatQrStatusInput $input): ApiResponse
    {
        $result = $this->qr->status($input->sceneId);

        return $this->success($result, 'api::messages.wechat_qr_status');
    }
}
