<?php

namespace Biin2013\LaravelApi\Support;

/**
 * HTTP status codes used as framework business codes.
 *
 * This package deliberately reuses standard HTTP status codes as its
 * framework-level business codes (code field in the envelope). Keeping them
 * as constants gives one source of truth for the config, handlers, controllers
 * and host applications, and avoids magic numbers spreading through code.
 *
 * Note: `code = 0` is reserved for success and is intentionally not a HTTP
 * status. Business modules should claim their own segment (1000+) instead of
 * reusing codes from this class.
 */
final class HttpStatus
{
    // 2xx Success
    public const OK = 200;
    public const CREATED = 201;
    public const ACCEPTED = 202;
    public const NO_CONTENT = 204;

    // 3xx Redirection
    public const MOVED_PERMANENTLY = 301;
    public const FOUND = 302;
    public const NOT_MODIFIED = 304;

    // 4xx Client Error
    public const BAD_REQUEST = 400;
    public const UNAUTHORIZED = 401;
    public const PAYMENT_REQUIRED = 402;
    public const FORBIDDEN = 403;
    public const NOT_FOUND = 404;
    public const METHOD_NOT_ALLOWED = 405;
    public const CONFLICT = 409;
    public const UNPROCESSABLE_ENTITY = 422;
    public const TOO_MANY_REQUESTS = 429;

    // 5xx Server Error
    public const INTERNAL_SERVER_ERROR = 500;
    public const NOT_IMPLEMENTED = 501;
    public const BAD_GATEWAY = 502;
    public const SERVICE_UNAVAILABLE = 503;
    public const GATEWAY_TIMEOUT = 504;

    /**
     * Whether the given code is a standard HTTP client/server error status.
     */
    public static function isError(int $code): bool
    {
        return $code >= 400 && $code <= 599;
    }
}
