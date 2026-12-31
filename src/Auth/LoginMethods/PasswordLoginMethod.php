<?php

namespace Biin2013\LaravelApi\Auth\LoginMethods;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Built-in default login method: credentials via Laravel's default guard.
 *
 * Keeps the original POST /auth/token behaviour (no extra validation rules,
 * Auth::attempt() against api.auth.credentials).
 */
class PasswordLoginMethod extends AbstractLoginMethod
{
    public function name(): string
    {
        return 'password';
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        $credentials = $request->only((array) config('api.auth.credentials', ['username', 'password']));

        return Auth::attempt($credentials) ? Auth::user() : null;
    }
}
