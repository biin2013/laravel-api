<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * POST /auth/token — exchange credentials for an access token.
 */
class IssueTokenController extends AuthController
{
    public function handle(Request $request): ApiResponse
    {
        $credentials = $request->only((array) config('api.auth.credentials', ['email', 'password']));

        if (! Auth::attempt($credentials)) {
            throw ApiException::of(HttpStatus::UNAUTHORIZED, message: 'api::messages.invalid_credentials');
        }

        /** @var \Illuminate\Contracts\Auth\Authenticatable $user */
        $user = Auth::user();

        return $this->success($this->tokens->issue($user), 'api::messages.token_issued');
    }
}
