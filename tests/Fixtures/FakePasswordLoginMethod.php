<?php

namespace Biin2013\LaravelApi\Tests\Fixtures;

use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

/**
 * A replacement password method used to prove config/module override.
 */
class FakePasswordLoginMethod extends AbstractLoginMethod
{
    public function name(): string
    {
        return 'password';
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        return $request->input('ticket') === 'custom' ? new User() : null;
    }
}
