<?php

namespace Biin2013\LaravelApi\Auth\LoginMethods;

use Biin2013\LaravelApi\Auth\Services\WechatQrService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * WeChat QR login method.
 *
 * A two-phase flow: the client first obtains a ticket (POST /auth/wechat/qr)
 * and displays the QR code; after the user scans and confirms, the client
 * exchanges the scene id for a token via POST /auth/token/wechat_qr.
 *
 * This method resolves the confirmed WeChat openid through WechatQrService and
 * then looks up the local user by that openid through the default guard's user
 * provider (retrieveByCredentials), mirroring how SmsLoginMethod resolves by
 * phone. The openid credential field is configurable via api.auth.wechat_qr.
 */
class WechatQrLoginMethod extends AbstractLoginMethod
{
    public function __construct(
        protected WechatQrService $qr,
    ) {
    }

    public function name(): string
    {
        return 'wechat_qr';
    }

    public function rules(): array
    {
        return [
            'scene_id' => ['required', 'string'],
        ];
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        $sceneId = (string) $request->input('scene_id');

        $openId = $this->qr->resolveOpenId($sceneId);

        $credentials = [$this->openIdField() => $openId];

        return Auth::getProvider()->retrieveByCredentials($credentials);
    }

    protected function openIdField(): string
    {
        return (string) config('api.auth.wechat_qr.openid_field', 'wechat_openid');
    }
}
