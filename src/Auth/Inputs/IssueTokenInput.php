<?php

namespace Biin2013\LaravelApi\Auth\Inputs;

use Biin2013\LaravelApi\Auth\Validators\IssueTokenValidator;
use Biin2013\LaravelApi\Contracts\InputContract;

/**
 * Validated input for POST /auth/token.
 *
 * The login method is resolved by the validator from the merged input (the
 * route parameter takes precedence over the configured method field because
 * the pipeline merges route parameters on top). Credentials contains only the
 * fields declared by the selected method's rules. Login methods still read the
 * raw Request at this stage, so credentials is informational until that
 * contract is migrated.
 */
final class IssueTokenInput implements InputContract
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(
        public readonly string $method,
        public readonly array $credentials = [],
    ) {
    }

    public static function validator(): string
    {
        return IssueTokenValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        $method = (string) ($validated['method'] ?? '');
        unset($validated['method']);

        return new static($method, $validated);
    }
}
