<?php

namespace Biin2013\LaravelApi\Error;

use RuntimeException;
use Throwable;

/**
 * Business exception carrying a registered error code and optional payload.
 */
class ApiException extends RuntimeException
{
    /** @var string|array<string, mixed>|null */
    protected string|array|null $messageDefinition;

    /**
     * @param array<string, mixed> $data
     * @param string|array<string, mixed>|null $message
     */
    public function __construct(
        protected int $errorCode,
        protected array $data = [],
        string|array|null $message = null,
        protected ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        $this->messageDefinition = $message;
        parent::__construct($this->stringify($message), $errorCode, $previous);
    }

    /**
     * @param array<string, mixed> $data
     * @param string|array<string, mixed>|null $message
     */
    public static function of(
        int $code,
        array $data = [],
        string|array|null $message = null,
        ?int $httpStatus = null,
        ?Throwable $previous = null,
    ): self {
        return new self($code, $data, $message, $httpStatus, $previous);
    }

    /**
     * The untranslated message: a translation key, a locale => message map,
     * or a plain string. Null means "resolve the message from the code"
     * (registry definition, falling back to `api::errors.{code}`).
     *
     * @return string|array<string, mixed>|null
     */
    public function messageDefinition(): string|array|null
    {
        return $this->messageDefinition;
    }

    public function errorCode(): int
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->data;
    }

    public function status(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @param string|array<string, mixed>|null $message
     */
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
