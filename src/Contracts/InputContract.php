<?php

namespace Biin2013\LaravelApi\Contracts;

/**
 * Marker contract for validated request input passed to a service.
 *
 * Implementations are immutable data carriers built exclusively from the
 * whitelist returned by their InputValidatorContract; they never read the raw
 * Request. The controller pipeline recognises this contract in a handle()
 * parameter, runs the declared validator over the merged input (route
 * parameters over query + body, route parameters winning) and injects the
 * constructed instance.
 */
interface InputContract
{
    /**
     * Validator responsible for this input.
     *
     * @return class-string<InputValidatorContract>
     */
    public static function validator(): string;

    /**
     * Build the input from validated, whitelisted data.
     *
     * Route parameters are part of the validated data: they take precedence
     * over query + body fields with the same key and reach the input only
     * when declared in the validator's rules.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): static;
}
