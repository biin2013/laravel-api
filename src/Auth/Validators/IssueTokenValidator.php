<?php

namespace Biin2013\LaravelApi\Auth\Validators;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Contracts\LoginMethodInterface;
use Biin2013\LaravelApi\Validation\ApiValidator;

/**
 * Validates POST /auth/token input against the selected login method's rules.
 *
 * The pipeline merges route parameters over query + body input with route
 * parameters winning, so the `{method}` route segment and the configured
 * method field arrive under the same key with the route value on top. Unknown
 * or disabled methods still fail with 400 before validation runs, preserving
 * that contract.
 */
final class IssueTokenValidator extends ApiValidator
{
    public function __construct(
        protected LoginMethodManager $methods,
    ) {
    }

    /**
     * Validate credentials and expose the resolved method name alongside them.
     *
     * @param  array<string, mixed>  $data  Route parameters (priority) + query + body input
     * @return array<string, mixed>
     *
     * @throws \Illuminate\Validation\ValidationException when the credentials fail the method's rules
     * @throws \Biin2013\LaravelApi\Error\ApiException when the method is unknown, disabled or not a string (400)
     */
    public function validate(array $data): array
    {
        $validated = parent::validate($data);
        unset($validated['method']);

        return ['method' => $this->resolveMethod($data)->name()] + $validated;
    }

    protected function rules(array $data): array
    {
        return $this->resolveMethod($data)->rules();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws \Biin2013\LaravelApi\Error\ApiException when the method is unknown, disabled or not a string (400)
     */
    protected function resolveMethod(array $data): LoginMethodInterface
    {
        return $this->methods->resolveFromInput($data);
    }
}
