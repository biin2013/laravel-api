<?php

namespace Biin2013\LaravelApi\Error;

use RuntimeException;
use Throwable;

/**
 * Business exception carrying a registered error code and optional payload.
 */
class ApiException extends RuntimeException
{
    protected string|array|null $messageDefinition;

    public function __construct(
        protected int $errorCode,
        string|array|null $message = null,
        protected array $data = [],
        protected ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        $this->messageDefinition = $message;
        parent::__construct($this->stringify($message), $errorCode, $previous);
    }

    public static function of(
        int $code,
        string|array|null $message = null,
        array $data = [],
        ?int $httpStatus = null,
        ?Throwable $previous = null,
    ): self {
        return new self($code, $message, $data, $httpStatus, $previous);
    }

    /**
     * The untranslated message: a translation key, a locale => message map,
     * or a plain string. Null means "use the registry message".
     */
    public function messageDefinition(): string|array|null
    {
        return $this->messageDefinition;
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

    protected static function stringify(string|array|null $message): string
    {
        if ($message === null) {
            return '';
        }
        if (is_string($message)) {
            return $message;
        }
        foreach ($message as $value) {
            if (is_scalar($value)) {
                return (string) $value;
            }
        }
        return '';
    }
}
