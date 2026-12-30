<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException;
use Biin2013\LaravelApi\Error\ApiErrorCode;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;

class ErrorCodeConstantsTest extends TestCase
{
    public function test_api_error_code_constants_mirror_http_status(): void
    {
        $this->assertSame(0, ApiErrorCode::SUCCESS);
        $this->assertSame(HttpStatus::BAD_REQUEST, ApiErrorCode::BAD_REQUEST);
        $this->assertSame(HttpStatus::UNAUTHORIZED, ApiErrorCode::UNAUTHORIZED);
        $this->assertSame(HttpStatus::NOT_FOUND, ApiErrorCode::NOT_FOUND);
        $this->assertSame(HttpStatus::INTERNAL_SERVER_ERROR, ApiErrorCode::INTERNAL_SERVER_ERROR);
    }

    public function test_aggregate_class_exposes_constants_from_all_interfaces(): void
    {
        $this->assertSame(FakeOrderErrorCode::ORDER_NOT_FOUND, FakeAggregateErrorCode::ORDER_NOT_FOUND);
        $this->assertSame(HttpStatus::BAD_REQUEST, FakeAggregateErrorCode::BAD_REQUEST);
    }

    public function test_register_code_constants_registers_messages_and_records_interface(): void
    {
        $manager = $this->app->make(ModuleManager::class);
        $registry = $this->app->make(ErrorCodeRegistry::class);
        $manager->register(new FakeConstantsModule('order', 10000, 10999, FakeOrderErrorCode::class));

        $this->assertTrue($registry->has(10001));
        $this->assertTrue($registry->has(10002));
        $this->assertSame('order', $registry->owner(10001));
        $this->assertSame('order::errors.order_not_found', $registry->definition(10001));
        $this->assertSame('order::errors.order_status_not_allowed', $registry->definition(10002));
        $this->assertSame(['order' => FakeOrderErrorCode::class], $manager->errorCodeInterfaces());
    }

    public function test_register_code_constants_rejects_non_integer_constant(): void
    {
        $manager = $this->app->make(ModuleManager::class);

        try {
            $manager->register(new FakeConstantsModule('order', 10000, 10999, FakeNonIntegerErrorCode::class));
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('must be an integer', $e->getMessage());
        }
    }

    public function test_register_code_constants_rejects_duplicate_values(): void
    {
        $manager = $this->app->make(ModuleManager::class);

        try {
            $manager->register(new FakeConstantsModule('order', 10000, 10999, FakeDuplicateValueErrorCode::class));
            $this->fail('Expected DuplicateCodeException was not thrown.');
        } catch (DuplicateCodeException $e) {
            $this->assertStringContainsString('[10001]', $e->getMessage());
        }
    }

    public function test_register_code_constants_is_atomic_when_a_code_is_outside_the_segment(): void
    {
        $manager = $this->app->make(ModuleManager::class);
        $registry = $this->app->make(ErrorCodeRegistry::class);

        try {
            $manager->register(new FakeConstantsModule('order', 10000, 10999, FakeOutOfSegmentErrorCode::class));
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('[20000]', $e->getMessage());
        }

        $this->assertFalse($registry->has(10001));
        $this->assertSame([], $manager->errorCodeInterfaces());
    }

    public function test_register_code_constants_rejects_empty_and_missing_interfaces(): void
    {
        $manager = $this->app->make(ModuleManager::class);

        try {
            $manager->register(new FakeConstantsModule('order', 10000, 10999, FakeEmptyErrorCode::class));
            $this->fail('Expected InvalidArgumentException was not thrown for an empty interface.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('declares no constants', $e->getMessage());
        }

        try {
            $manager->register(new FakeConstantsModule('missing', 11000, 11999, 'Non\\Existent\\ErrorCode'));
            $this->fail('Expected InvalidArgumentException was not thrown for a missing interface.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('does not exist', $e->getMessage());
        }
    }
}

interface FakeOrderErrorCode
{
    public const ORDER_NOT_FOUND = 10001;
    public const ORDER_STATUS_NOT_ALLOWED = 10002;
}

final class FakeAggregateErrorCode implements ApiErrorCode, FakeOrderErrorCode
{
}

interface FakeNonIntegerErrorCode
{
    public const BAD_CODE = 'not-an-int';
}

interface FakeDuplicateValueErrorCode
{
    public const FIRST = 10001;
    public const SECOND = 10001;
}

interface FakeOutOfSegmentErrorCode
{
    public const INSIDE = 10001;
    public const OUTSIDE = 20000;
}

interface FakeEmptyErrorCode
{
}

class FakeConstantsModule implements ModuleInterface
{
    public function __construct(
        protected string $name,
        protected int $start,
        protected int $end,
        protected string $constantsInterface,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function namespace(): string
    {
        return 'Acme\\' . ucfirst($this->name);
    }

    public function codeRange(): array
    {
        return ['start' => $this->start, 'end' => $this->end];
    }

    public function register(ModuleManager $manager): void
    {
        $manager->registerCodeConstants($this->name, $this->constantsInterface, $this->name . '::errors.');
    }

    public function boot(ModuleManager $manager): void
    {
    }
}
