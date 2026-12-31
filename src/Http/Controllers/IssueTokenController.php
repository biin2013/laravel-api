<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Inputs\IssueTokenInput;
use Biin2013\LaravelApi\Auth\Services\TokenIssueService;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Request;

/**
 * POST /auth/token (or /auth/token/{method}) — exchange credentials for an access token.
 *
 * Input is validated by IssueTokenValidator, whose rules depend on the selected
 * login method (route parameter wins over the configured method field). The
 * controller forwards the validated method to TokenIssueService; credential
 * reading still goes through the Request until login methods migrate to array
 * credentials.
 */
class IssueTokenController extends ApiController
{
    public function __construct(
        protected TokenIssueService $issuer,
    ) {
    }

    public function handle(IssueTokenInput $input, Request $request): ApiResponse
    {
        $result = $this->issuer->issue($request, $input->method);

        return $this->success($result, 'api::messages.token_issued');
    }
}
