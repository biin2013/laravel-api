<?php

namespace Biin2013\LaravelApi\Services;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Macroable;

/**
 * Base class for business services.
 *
 * Services are the sole home of business logic: orchestration, transactions,
 * business rules and cross-domain coordination. Controllers only forward
 * requests to them (see docs/分层规范.md). To keep services reusable outside
 * HTTP, they must never depend on a Request or return a Response — they return
 * domain data (arrays / DTOs / value objects / models) and signal failures by
 * throwing ApiException, which the global handler turns into the standard
 * envelope.
 *
 * Modules may extend the base class at runtime via Macroable, without adding
 * a trait to every subclass:
 *
 *     ApiService::macro('findOrFail', function (string $model, mixed $id): mixed {
 *         return $model::query()->find($id) ?? $this->notFound();
 *     });
 */
abstract class ApiService
{
    use Macroable;

    /**
     * Fail with a business exception carrying a registered error code.
     *
     * The message is resolved from the error-code registry when omitted.
     *
     * @param array<string, mixed> $data
     * @param string|array<string, mixed>|null $message
     * @return never
     */
    protected function fail(int $code, array $data = [], string|array|null $message = null): never
    {
        throw ApiException::of($code, $data, $message);
    }

    /**
     * Fail with a 404 business exception.
     *
     * @param string|array<string, mixed>|null $message
     * @return never
     */
    protected function notFound(string|array|null $message = null): never
    {
        $this->fail(HttpStatus::NOT_FOUND, message: $message);
    }

    /**
     * Run the given callback inside a database transaction.
     *
     * @param callable(\Illuminate\Database\Connection): mixed $callback
     */
    protected function transaction(callable $callback, int $attempts = 1): mixed
    {
        return DB::transaction(\Closure::fromCallable($callback), $attempts);
    }
}
