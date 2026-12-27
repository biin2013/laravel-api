<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Auth\LoginMethodManager;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;

/**
 * POST /auth/token (or /auth/token/{method}) — exchange credentials for an access token.
 *
 * The login method is selected by the {method} route parameter or by the
 * configured input field (default: `method`). When absent, the configured
 * default method (`password` by default) is used for backward compatibility.
 */
class IssueTokenController extends AuthController
{
    public function handle(Request $request, ?string $method = null): ApiResponse
    {
        $methodName = $method ?? $request->input((string) config('api.auth.method_field', 'method'));

        if ($methodName !== null && !is_string($methodName)) {
            throw ApiException::of(HttpStatus::BAD_REQUEST, message: 'api::messages.unsupported_login_method');
        }

        $loginMethod = app(LoginMethodManager::class)->resolve($methodName);

        $this->validate($request, $loginMethod->rules());

        $user = $loginMethod->authenticate($request);
        if ($user === null) {
            throw ApiException::of(HttpStatus::UNAUTHORIZED, message: 'api::messages.invalid_credentials');
        }

        return $this->success($this->tokens->issue($user), 'api::messages.token_issued');
    }
}
