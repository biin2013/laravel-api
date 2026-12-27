<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use LogicException;

/**
 * Placeholder SmsSenderInterface binding.
 *
 * The core package ships no SMS provider integration. This default
 * implementation fails loudly so that forgetting to bind a real sender is
 * caught during development rather than silently dropping codes. Host
 * applications must rebind SmsSenderInterface to a provider-backed sender
 * (e.g. one wrapping overtrue/easy-sms).
 */
class NullSmsSender implements SmsSenderInterface
{
    public function send(string $phone, string $code): void
    {
        throw new LogicException(
            'No SMS sender is configured. Bind ' . SmsSenderInterface::class
            . ' to a provider-backed implementation to send verification codes.'
        );
    }
}
