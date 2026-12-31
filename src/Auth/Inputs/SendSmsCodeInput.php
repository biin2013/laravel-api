<?php

namespace Biin2013\LaravelApi\Auth\Inputs;

use Biin2013\LaravelApi\Auth\Validators\SendSmsCodeValidator;
use Biin2013\LaravelApi\Contracts\InputContract;

/**
 * Validated input for requesting an SMS verification code.
 */
final class SendSmsCodeInput implements InputContract
{
    public function __construct(
        public readonly string $phone,
        public readonly ?string $purpose = null,
    ) {
    }

    public static function validator(): string
    {
        return SendSmsCodeValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static(
            phone: (string) ($validated['phone'] ?? ''),
            purpose: isset($validated['purpose']) ? (string) $validated['purpose'] : null,
        );
    }
}
