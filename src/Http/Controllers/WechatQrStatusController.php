<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Services\WechatQrService;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Request;

/**
 * POST /auth/wechat/qr/status — poll the scan status of a QR login ticket.
 *
 * Returns the current status (pending / scanned / confirmed) so the client can
 * render the standard WeChat login UX (e.g. an "already scanned, awaiting
 * confirmation" overlay) before exchanging the scene id for a token.
 */
class WechatQrStatusController extends ApiController
{
    public function __construct(
        protected WechatQrService $qr,
    ) {
    }

    public function handle(Request $request): ApiResponse
    {
        $this->validate($request, [
            'scene_id' => ['required', 'string'],
        ]);

        $result = $this->qr->status((string) $request->input('scene_id'));

        return $this->success($result, 'api::messages.wechat_qr_status');
    }
}
