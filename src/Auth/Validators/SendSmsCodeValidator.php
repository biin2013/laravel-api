<?php

namespace Biin2013\LaravelApi\Auth\Validators;

use Biin2013\LaravelApi\Validation\ApiValidator;

/**
 * Validates input for POST /auth/sms/code.
 */
final class SendSmsCodeValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        return [
            'phone' => ['required', 'string'],
            'purpose' => ['sometimes', 'nullable', 'string'],
        ];
    }

    protected function prepare(array $data): array
    {
        if (array_key_exists('purpose', $data) && is_string($data['purpose'])) {
            $data['purpose'] = trim($data['purpose']);
            if ($data['purpose'] === '') {
                $data['purpose'] = null;
            }
        }

        return $data;
    }
}
