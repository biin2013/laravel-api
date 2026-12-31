<?php

namespace Biin2013\LaravelApi\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface TokenServiceInterface
{
    /**
     * Issue a new access token.
     *
     * @param array<int, string> $abilities
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     */
    public function issue(Authenticatable $user, ?string $name = null, array $abilities = ['*'], ?int $ttl = null): array;

    /**
     * Revoke the current (or given) token id for the user.
     */
    public function revoke(Authenticatable $user, ?int $tokenId = null): bool;

    /**
     * Revoke the current token and issue a fresh one.
     *
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     */
    public function refresh(Authenticatable $user): array;
}
