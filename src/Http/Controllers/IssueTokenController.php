<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\Services\TokenIssueService;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Request;

/**
 * POST /auth/token (or /auth/token/{method}) — exchange credentials for an access token.
 *
 * Thin forwarder: validates the input, delegates the credential exchange to
 * TokenIssueService and wraps the result. All authentication orchestration
 * (method selection, authenticate, token issuing) lives in the service layer.
 */
class IssueTokenController extends ApiController
{
    public function __construct(
        protected TokenIssueService $issuer,
    ) {
    }

    public function handle(Request $request, ?string $method = null): ApiResponse
    {
        $this->validate($request, $this->issuer->rulesFor($request, $method));

        $result = $this->issuer->issue($request, $method);

        return $this->success($result, 'api::messages.token_issued');
    }
}
