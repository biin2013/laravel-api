<?php

namespace Biin2013\LaravelApi\Error;

use RuntimeException;
use Throwable;

/**
 * Business exception carrying a registered error code and optional payload.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        protected int $errorCode,
        ?string $message = null,
        protected array $data = [],
        protected ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?? '', $errorCode, $previous);
    }

    public static function of(
        int $code,
        ?string $message = null,
        array $data = [],
        ?int $httpStatus = null,
        ?Throwable $previous = null,
    ): self {
        return new self($code, $message, $data, $httpStatus, $previous);
    }

    public function errorCode(): int
    {
        return $this->errorCode;
    }

    public function payload(): array
    {
        return $this->data;
    }

    public function status(): ?int
    {
        return $this->httpStatus;
    }
}
