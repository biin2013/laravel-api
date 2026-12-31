<?php

namespace Biin2013\LaravelApi\Contracts;

/**
 * Validates request input before it reaches a service.
 *
 * Implementations own input-legality rules only (required, type, format,
 * length). Business rules that depend on persisted state stay in the service
 * layer. Validators are resolved from the container per request and must be
 * stateless.
 */
interface InputValidatorContract
{
    /**
     * Validate merged input and return only the whitelisted, validated data.
     *
     * The pipeline passes route parameters merged over query + body input
     * with route parameters taking precedence, so validators see one
     * uniform data set and path identifiers cannot be spoofed by the body.
     *
     * @param  array<string, mixed>  $data  Route parameters (priority) + query + body input
     * @return array<string, mixed>
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate(array $data): array;
}
