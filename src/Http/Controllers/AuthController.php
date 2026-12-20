<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;

/**
 * Shared base for the authentication single-action controllers.
 *
 * Holds the token service dependency; each concrete controller implements a
 * single handle() for one endpoint.
 */
abstract class AuthController extends ApiController
{
    public function __construct(
        protected TokenServiceInterface $tokens,
    ) {
    }
}
