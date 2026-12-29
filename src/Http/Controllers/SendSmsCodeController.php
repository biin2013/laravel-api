<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Services\SmsCodeService;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;

/**
 * POST /auth/sms/code — request a verification code by phone.
 *
 * Generates, persists and dispatches a fresh SMS code through SmsCodeService.
 * The code is then exchanged for a token by POST /auth/token/sms.
 */
class SendSmsCodeController extends ApiController
{
    public function __construct(
        protected SmsCodeService $codes,
    ) {
    }

    public function handle(Request $request): ApiResponse
    {
        $this->validate($request, [
            'phone' => ['required', 'string'],
            'purpose' => ['sometimes', 'nullable', 'string'],
        ]);

        $phone = (string) $request->input('phone');
        $purpose = $request->input('purpose');

        $result = $this->codes->send($phone, is_string($purpose) && trim($purpose) !== '' ? $purpose : null);

        return $this->success($result, 'api::messages.sms_code_sent');
    }
}
