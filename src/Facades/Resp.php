<?php

namespace Biin2013\LaravelApi\Facades;

use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Response\ResponseFactory;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Facade;

/**
 * @method static ApiResponse envelope(int $code, string|array<string, mixed>|null $message = null, mixed $data = null, ?int $httpStatus = null)
 * @method static ApiResponse success(mixed $data = null, string|array<string, mixed>|null $message = null, ?int $httpStatus = null)
 * @method static ApiResponse fail(int $code, string|array<string, mixed>|null $message = null, mixed $data = null, ?int $httpStatus = null)
 * @method static Response render(ApiResponse $response, ?string $format = null)
 * @method static Response ok(mixed $data = null, string|array<string, mixed>|null $message = null)
 * @method static Response error(int $code, string|array<string, mixed>|null $message = null, mixed $data = null)
 *
 * @see ResponseFactory
 */
class Resp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'api.response';
    }
}
