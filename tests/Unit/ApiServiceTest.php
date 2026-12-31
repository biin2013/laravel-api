<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Services\ApiService;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use LogicException;

class ApiServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        ApiService::flushMacros();

        parent::tearDown();
    }

    public function test_fail_throws_api_exception_with_code(): void
    {
        $service = new class extends ApiService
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
        $service = new class extends ApiService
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
        $service = new class extends ApiService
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
        $service = new class extends ApiService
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
        $service = new class extends ApiService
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

    public function test_macro_can_use_protected_helpers_without_trait(): void
    {
        ApiServiceMacros::registerFindOrFail();

        $service = new MacroConsumerService();

        try {
            $service->find('');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(HttpStatus::NOT_FOUND, $e->errorCode());
        }

        try {
            $service->find('x');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(10001, $e->errorCode());
            $this->assertSame(['value' => 'x'], $e->payload());
        }
    }

    public function test_macro_is_callable_externally_and_can_be_flushed(): void
    {
        ApiService::macro('greet', fn (string $name): string => 'Hello ' . $name);

        $service = new GreetService();

        $this->assertTrue(ApiService::hasMacro('greet'));
        $this->assertSame('Hello Ada', $service->greet('Ada'));

        ApiService::flushMacros();

        $this->assertFalse(ApiService::hasMacro('greet'));
    }
}

/**
 * @method void findOrFail(string $value)
 */
class MacroConsumerService extends ApiService
{
    public function find(string $value): void
    {
        $this->findOrFail($value);
    }
}

/**
 * @method string greet(string $name)
 */
class GreetService extends ApiService
{
}

/**
 * Hosts macro definitions inside an ApiService subclass so the closures are
 * analysed against the service context they are bound to at runtime.
 */
class ApiServiceMacros extends ApiService
{
    public static function registerFindOrFail(): void
    {
        ApiService::macro('findOrFail', function (string $value): never {
            if ($value === '') {
                $this->notFound();
            }

            $this->fail(10001, ['value' => $value], '订单不存在');
        });
    }
}
