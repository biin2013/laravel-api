<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;

/**
 * POST /auth/token/refresh — rotate the current token.
 */
class RefreshTokenController extends AuthController
{
    public function handle(Request $request): ApiResponse
    {
        $user = $request->user();
        if ($user === null) {
            throw ApiException::of(HttpStatus::UNAUTHORIZED);
        }

        return $this->success($this->tokens->refresh($user), 'api::messages.token_refreshed');
    }
}
