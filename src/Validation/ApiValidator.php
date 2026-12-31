<?php

namespace Biin2013\LaravelApi\Validation;

use Biin2013\LaravelApi\Contracts\InputValidatorContract;
use Illuminate\Support\Facades\Validator;

/**
 * Convenience base class for input validators.
 *
 * Subclasses declare rules() and may override prepare() to normalise input
 * (trim, empty string to null, ...) before validation. validate() returns only
 * the whitelisted keys declared in rules(), so undeclared request fields can
 * never reach the input DTO.
 *
 * Route parameters are merged into $data by the pipeline with route
 * parameters taking precedence over query + body input, so they are validated
 * and read exactly like any other field.
 */
abstract class ApiValidator implements InputValidatorContract
{
    /**
     * Validate input and return whitelisted data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validate(array $data): array
    {
        $prepared = $this->prepare($data);

        return Validator::make(
            $prepared,
            $this->rules($prepared),
            $this->messages(),
            $this->attributes(),
        )->validate();
    }

    /**
     * Validation rules for the input.
     *
     * @param  array<string, mixed>  $data  Prepared input (route parameters + query + body)
     * @return array<string, mixed>
     */
    abstract protected function rules(array $data): array;

    /**
     * Normalise input before rules run (e.g. trim, empty string to null).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepare(array $data): array
    {
        return $data;
    }

    /**
     * Custom validation messages, keyed by "field.rule".
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [];
    }

    /**
     * Human-readable field names for error messages.
     *
     * @return array<string, string>
     */
    protected function attributes(): array
    {
        return [];
    }
}
