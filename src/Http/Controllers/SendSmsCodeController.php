<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Inputs\SendSmsCodeInput;
use Biin2013\LaravelApi\Auth\Services\SmsCodeService;
use Biin2013\LaravelApi\Response\ApiResponse;

/**
 * POST /auth/sms/code — request a verification code by phone.
 *
 * Input is validated by SendSmsCodeValidator through the controller pipeline;
 * the controller only forwards the validated DTO to SmsCodeService.
 */
class SendSmsCodeController extends ApiController
{
    public function __construct(
        protected SmsCodeService $codes,
    ) {
    }

    public function handle(SendSmsCodeInput $input): ApiResponse
    {
        $result = $this->codes->send($input->phone, $input->purpose);

        return $this->success($result, 'api::messages.sms_code_sent');
    }
}
