<?php

namespace Biin2013\LaravelApi\Auth\Services;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Services\ApiService;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;

/**
 * Orchestrates the credential -> access-token exchange.
 *
 * Selects the login method, authenticates the request and issues a Sanctum
 * token. The controller only forwards the request here; the method selection
 * and the invalid-credentials (401) decision now live in the service layer,
 * so the same flow is reusable outside HTTP (jobs, tests, etc.).
 *
 * The Request is passed in as a method argument (not injected), because a
 * login method needs it to read its credentials — it is data, not a framework
 * dependency of this service.
 */
class TokenIssueService extends ApiService
{
    public function __construct(
        protected LoginMethodManager $methods,
        protected TokenServiceInterface $tokens,
    ) {
    }

    /**
     * Exchange the request credentials for a fresh access token.
     *
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     *
     * @throws ApiException when the method is unsupported (400) or the
     *                      credentials are invalid (401).
     */
    public function issue(Request $request, ?string $method = null): array
    {
        $loginMethod = $this->methods->resolveFromInput($request->all(), $method);

        $user = $loginMethod->authenticate($request);
        if ($user === null) {
            throw ApiException::of(
                HttpStatus::UNAUTHORIZED,
                message: 'api::messages.invalid_credentials'
            );
        }

        return $this->tokens->issue($user);
    }

    /**
     * Validation rules for the login method selected by the request.
     *
     * @deprecated Input rules are owned by IssueTokenValidator; this method
     *             is kept for backward compatibility and will be removed in
     *             the next major version.
     *
     * @return array<string, mixed>
     *
     * @throws ApiException when the method is unsupported (400).
     */
    public function rulesFor(Request $request, ?string $method = null): array
    {
        return $this->methods->resolveFromInput($request->all(), $method)->rules();
    }
}
