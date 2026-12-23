<?php

namespace Biin2013\LaravelApi\Error;

use Biin2013\LaravelApi\Support\HttpStatus;

/**
 * Framework-level error code constants.
 *
 * Implemented by the host application's aggregate ErrorCode class together
 * with module-specific constant interfaces, so every code is a real class
 * constant with full IDE autocompletion and static analysis support:
 *
 * ```php
 * final class ErrorCode implements FrameworkErrorCode, OrderErrorCode {}
 * ErrorCode::ORDER_NOT_FOUND;
 * ```
 *
 * Constants mirror HttpStatus (the single source of truth for framework codes)
 * plus SUCCESS = 0. Business modules must claim their own segments (>= 1000)
 * and prefix their constant names to avoid collisions with other interfaces.
 */
interface FrameworkErrorCode
{
    /** Reserved success code (config('api.error_segments.success')). */
    public const SUCCESS = 0;

    // 2xx
    public const OK = HttpStatus::OK;
    public const CREATED = HttpStatus::CREATED;
    public const ACCEPTED = HttpStatus::ACCEPTED;
    public const NO_CONTENT = HttpStatus::NO_CONTENT;

    // 3xx
    public const MOVED_PERMANENTLY = HttpStatus::MOVED_PERMANENTLY;
    public const FOUND = HttpStatus::FOUND;
    public const NOT_MODIFIED = HttpStatus::NOT_MODIFIED;

    // 4xx
    public const BAD_REQUEST = HttpStatus::BAD_REQUEST;
    public const UNAUTHORIZED = HttpStatus::UNAUTHORIZED;
    public const PAYMENT_REQUIRED = HttpStatus::PAYMENT_REQUIRED;
    public const FORBIDDEN = HttpStatus::FORBIDDEN;
    public const NOT_FOUND = HttpStatus::NOT_FOUND;
    public const METHOD_NOT_ALLOWED = HttpStatus::METHOD_NOT_ALLOWED;
    public const CONFLICT = HttpStatus::CONFLICT;
    public const UNPROCESSABLE_ENTITY = HttpStatus::UNPROCESSABLE_ENTITY;
    public const TOO_MANY_REQUESTS = HttpStatus::TOO_MANY_REQUESTS;

    // 5xx
    public const INTERNAL_SERVER_ERROR = HttpStatus::INTERNAL_SERVER_ERROR;
    public const NOT_IMPLEMENTED = HttpStatus::NOT_IMPLEMENTED;
    public const BAD_GATEWAY = HttpStatus::BAD_GATEWAY;
    public const SERVICE_UNAVAILABLE = HttpStatus::SERVICE_UNAVAILABLE;
    public const GATEWAY_TIMEOUT = HttpStatus::GATEWAY_TIMEOUT;
}
