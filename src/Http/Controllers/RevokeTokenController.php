<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;

/**
 * DELETE /auth/token — revoke the current token.
 */
class RevokeTokenController extends AuthController
{
    public function handle(Request $request): ApiResponse
    {
        $user = $request->user();
        if ($user === null) {
            throw ApiException::of(HttpStatus::UNAUTHORIZED);
        }

        $this->tokens->revoke($user);

        return $this->success([], 'api::messages.token_revoked');
    }
}
