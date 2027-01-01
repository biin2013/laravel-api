<?php

use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Response\ResponseFactory;
use Illuminate\Database\Eloquent\Model;

if (!function_exists('api_envelope')) {
    /**
     * @param string|array<string, mixed>|null $message
     */
    function api_envelope(int $code, string|array|null $message = null, mixed $data = null, ?int $httpStatus = null): ApiResponse
    {
        return app(ResponseFactory::class)->envelope($code, $message, $data, $httpStatus);
    }
}

if (!function_exists('api_success')) {
    /**
     * @param string|array<string, mixed>|null $message
     */
    function api_success(mixed $data = null, string|array|null $message = null): ApiResponse
    {
        return app(ResponseFactory::class)->success($data, $message);
    }
}

if (!function_exists('api_fail')) {
    /**
     * @param string|array<string, mixed>|null $message
     */
    function api_fail(int $code, string|array|null $message = null, mixed $data = null): ApiResponse
    {
        return app(ResponseFactory::class)->fail($code, $message, $data);
    }
}

if (!function_exists('api_ok')) {
    /**
     * @param string|array<string, mixed>|null $message
     */
    function api_ok(mixed $data = null, string|array|null $message = null): Illuminate\Http\Response
    {
        return app(ResponseFactory::class)->ok($data, $message);
    }
}

if (!function_exists('api_error')) {
    /**
     * @param string|array<string, mixed>|null $message
     */
    function api_error(int $code, string|array|null $message = null, mixed $data = null): Illuminate\Http\Response
    {
        return app(ResponseFactory::class)->error($code, $message, $data);
    }
}

if (!function_exists('api_date_to_string')) {
    /**
     * Format a date attribute of the given model using that model's own date
     * format, so output DTOs never hardcode a format string.
     *
     * @throws InvalidArgumentException When the attribute is not a date value.
     */
    function api_date_to_string(Model $model, string $attribute): ?string
    {
        $value = $model->getAttribute($attribute);

        if ($value === null) {
            return null;
        }

        if (!$value instanceof DateTimeInterface) {
            throw new InvalidArgumentException(sprintf(
                'Attribute [%s] on model [%s] is not a date.',
                $attribute,
                $model::class,
            ));
        }

        return $value->format($model->getDateFormat());
    }
}
