<?php

namespace Biin2013\LaravelApi\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * One pluggable way of obtaining an access token (password, SMS, WeChat QR,
 * third-party OAuth, etc.).
 *
 * Implementations are registered in LoginMethodManager by name and selected
 * per request via the configured method field (or the {method} route segment).
 */
interface LoginMethodInterface
{
    /**
     * Unique identifier used to select this method, e.g. "password" / "sms".
     */
    public function name(): string;

    /**
     * Validation rules applied to the request before authenticate().
     * Return an empty array to skip validation.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Verify the incoming request and return the authenticated user.
     *
     * Returning null is treated as invalid credentials (401). Implementations
     * may also throw an ApiException to report method-specific failures such
     * as an expired verification code or an unbound third-party account.
     */
    public function authenticate(Request $request): ?Authenticatable;
}
