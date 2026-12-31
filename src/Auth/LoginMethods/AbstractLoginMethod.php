<?php

namespace Biin2013\LaravelApi\Auth\LoginMethods;

use Biin2013\LaravelApi\Contracts\LoginMethodInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Support\HttpStatus;

/**
 * Convenience base for login methods: no validation rules by default and a
 * helper for raising method-specific authentication failures.
 */
abstract class AbstractLoginMethod implements LoginMethodInterface
{
    public function rules(): array
    {
        return [];
    }

    /**
     * Abort with a custom code/message (e.g. an expired SMS code).
     *
     * @param string|array<string, mixed>|null $message
     * @param array<string, mixed> $data
     */
    protected function fail(int $code, string|array|null $message = null, array $data = []): never
    {
        throw ApiException::of($code, $data, $message);
    }

    protected function invalidCredentials(): never
    {
        $this->fail(HttpStatus::UNAUTHORIZED, 'api::messages.invalid_credentials');
    }
}
