<?php

namespace Biin2013\LaravelApi\Contracts;

/**
 * Abstraction over sending SMS verification codes.
 *
 * The core package never talks to a SMS gateway directly; it only generates,
 * stores and verifies codes, then hands the actual delivery to an
 * implementation of this interface bound by the host application (e.g. one
 * backed by overtrue/easy-sms, a provider SDK, or a test double).
 *
 * Implementations should throw a RuntimeException (or an ApiException carrying
 * a business code) on failure so callers can surface a localized error.
 */
interface SmsSenderInterface
{
    /**
     * Send a verification code to the given phone number.
     *
     * @param string $phone E.164 or otherwise provider-accepted phone number.
     * @param string $code  The generated verification code.
     */
    public function send(string $phone, string $code): void;
}
