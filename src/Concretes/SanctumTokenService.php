<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Sanctum\Contracts\HasApiTokens as HasApiTokensContract;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum-backed token service with configurable TTL.
 *
 * The user model must use the HasApiTokens trait.
 */
class SanctumTokenService implements TokenServiceInterface
{
    /**
     * @param array<int, string> $abilities
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     */
    public function issue(
        Authenticatable $user,
        ?string $name = null,
        array $abilities = ['*'],
        ?int $ttl = null,
    ): array {
        $this->assertTokenCapable($user);

        /** @var Authenticatable&HasApiTokensContract $user */
        $name ??= (string) config('api.auth.token_name', 'api-token');
        $abilities = $abilities ?: (array) config('api.auth.abilities', ['*']);
        $ttl ??= $this->ttl();

        $expiresAt = $ttl !== null ? now()->addMinutes($ttl) : null;

        /** @var \Laravel\Sanctum\NewAccessToken $newToken */
        $newToken = $user->createToken($name, $abilities, $expiresAt);

        return $this->payload($newToken->plainTextToken, $ttl);
    }

    public function revoke(Authenticatable $user, ?int $tokenId = null): bool
    {
        /** @var Authenticatable&HasApiTokensContract $user */
        if ($tokenId !== null) {
            $token = PersonalAccessToken::where('id', $tokenId)
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getAuthIdentifier())
                ->first();

            return $token ? (bool) $token->delete() : false;
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            return (bool) $token->delete();
        }

        return false;
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     */
    public function refresh(Authenticatable $user): array
    {
        $this->revoke($user);
        return $this->issue($user);
    }

    protected function ttl(): ?int
    {
        $ttl = config('api.auth.token_ttl', 120);
        return $ttl === null ? null : max(1, (int) $ttl);
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int|null}
     */
    protected function payload(string $plainTextToken, ?int $ttl): array
    {
        return [
            'access_token' => $plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
        ];
    }

    protected function assertTokenCapable(Authenticatable $user): void
    {
        if (!in_array(HasApiTokens::class, class_uses_recursive($user), true)) {
            throw new \LogicException(
                get_class($user) . ' must use the ' . HasApiTokens::class . ' trait to issue Sanctum tokens.'
            );
        }
    }
}
