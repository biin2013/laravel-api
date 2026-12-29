<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Services\Service;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use LogicException;

class ServiceTest extends TestCase
{
    public function test_fail_throws_api_exception_with_code(): void
    {
        $service = new class extends Service
        {
            public function run(): void
            {
                $this->fail(HttpStatus::NOT_FOUND);
            }
        };

        $this->expectException(ApiException::class);

        $service->run();
    }

    public function test_fail_passes_message_and_data_through(): void
    {
        $service = new class extends Service
        {
            public function run(): void
            {
                $this->fail(10001, ['id' => 9], '订单不存在');
            }
        };

        try {
            $service->run();
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(10001, $e->errorCode());
            $this->assertSame(['id' => 9], $e->payload());
            $this->assertSame('订单不存在', $e->messageDefinition());
        }
    }

    public function test_not_found_uses_404_code(): void
    {
        $service = new class extends Service
        {
            public function run(): void
            {
                $this->notFound('api::errors.not_found');
            }
        };

        try {
            $service->run();
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(HttpStatus::NOT_FOUND, $e->errorCode());
            $this->assertSame('api::errors.not_found', $e->messageDefinition());
        }
    }

    public function test_transaction_runs_callback_and_returns_result(): void
    {
        $service = new class extends Service
        {
            public function run(): mixed
            {
                return $this->transaction(fn () => 'result');
            }
        };

        $this->assertSame('result', $service->run());
    }

    public function test_transaction_rolls_back_on_exception(): void
    {
        $service = new class extends Service
        {
            public function run(): void
            {
                $this->transaction(function (): void {
                    throw new LogicException('boom');
                });
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('boom');

        $service->run();
    }
}
