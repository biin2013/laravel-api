<?php

namespace Biin2013\LaravelApi\Tests\Fixtures;

use Biin2013\LaravelApi\Contracts\SmsSenderInterface;

/**
 * Test sender that records the last sent code for assertions.
 */
class FakeSmsSender implements SmsSenderInterface
{
    /** @var array<int, array{phone: string, code: string}> */
    public array $sent = [];

    public function send(string $phone, string $code): void
    {
        $this->sent[] = ['phone' => $phone, 'code' => $code];
    }

    public function lastCode(): ?string
    {
        return $this->sent ? $this->sent[array_key_last($this->sent)]['code'] : null;
    }
}
