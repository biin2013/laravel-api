<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;

class ErrorRegistryTest extends TestCase
{
    public function test_framework_codes_are_preloaded(): void
    {
        $registry = $this->app->make(ErrorCodeRegistry::class);

        $this->assertTrue($registry->has(HttpStatus::UNPROCESSABLE_ENTITY));
        $this->assertSame('framework', $registry->owner(HttpStatus::FORBIDDEN));
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $registry = $this->app->make(ErrorCodeRegistry::class);

        $this->expectException(DuplicateCodeException::class);
        $registry->register(HttpStatus::UNPROCESSABLE_ENTITY, 'Duplicate', 'test');
    }

    public function test_message_can_be_overridden(): void
    {
        $registry = $this->app->make(ErrorCodeRegistry::class);

        $registry->override(HttpStatus::FORBIDDEN, 'Custom validation message');

        $this->assertSame('Custom validation message', $registry->message(HttpStatus::FORBIDDEN));
    }

    public function test_module_segment_conflict_is_rejected(): void
    {
        $registry = new ErrorCodeRegistry();

        $registry->claimSegment('order', 10000, 10999);

        $this->expectException(DuplicateCodeException::class);
        $registry->claimSegment('payment', 10500, 11500);
    }

    public function test_non_overlapping_segments_are_allowed(): void
    {
        $registry = new ErrorCodeRegistry();

        $registry->claimSegment('order', 10000, 10999);
        $registry->claimSegment('payment', 11000, 11999);

        $this->assertSame(['start' => 11000, 'end' => 11999], $registry->segment('payment'));
    }

    public function test_success_code_is_reserved(): void
    {
        $registry = new ErrorCodeRegistry();

        $this->expectException(\InvalidArgumentException::class);
        $registry->register(0, 'success', 'framework');
    }

    public function test_batch_registration_accepts_code_message_pairs(): void
    {
        $registry = new ErrorCodeRegistry();
        $registry->claimSegment('order', 10000, 10999);

        $registry->registerMany([
            10001 => 'Order not found',
            10002 => ['en' => 'Order paid', 'zh_CN' => '订单已支付'],
            '10003' => 'api::errors.403',
        ], 'order');

        $this->assertSame('Order not found', $registry->message(10001));
        $this->assertSame('订单已支付', $registry->message(10002, 'zh_CN'));
        $this->assertSame('Order paid', $registry->message(10002, 'en'));
        $this->assertSame('Forbidden', $registry->message(10003, 'en'));
        $this->assertSame('order', $registry->owner(10001));
        $this->assertSame('order', $registry->owner(10003));
    }

    public function test_batch_registration_defaults_to_framework_owner(): void
    {
        $registry = new ErrorCodeRegistry();

        $registry->registerMany([10001 => 'Custom error']);

        $this->assertSame('framework', $registry->owner(10001));
        $this->assertSame('Custom error', $registry->message(10001));
    }

    public function test_batch_registration_is_atomic_on_duplicate(): void
    {
        $registry = new ErrorCodeRegistry();
        $registry->register(10002, 'Original');

        try {
            $registry->registerMany([
                10001 => 'First',
                10002 => 'Duplicate',
                10003 => 'Last',
            ]);
            $this->fail('Expected DuplicateCodeException was not thrown.');
        } catch (DuplicateCodeException $e) {
            $this->assertStringContainsString('[10002]', $e->getMessage());
        }

        $this->assertFalse($registry->has(10001));
        $this->assertFalse($registry->has(10003));
        $this->assertSame('Original', $registry->message(10002));
    }

    public function test_batch_registration_rejects_invalid_code_keys(): void
    {
        $registry = new ErrorCodeRegistry();

        $this->expectException(\InvalidArgumentException::class);
        $registry->registerMany(['not-a-code' => 'Invalid']);
    }

    public function test_batch_registration_rejects_invalid_message_definitions(): void
    {
        $registry = new ErrorCodeRegistry();

        $this->expectException(\InvalidArgumentException::class);
        $registry->registerMany([10001 => 123]);
    }

    public function test_batch_registration_rejects_reserved_success_code(): void
    {
        $registry = new ErrorCodeRegistry();

        $this->expectException(\InvalidArgumentException::class);
        $registry->registerMany([0 => 'success']);
    }

    public function test_batch_registration_rejects_codes_outside_module_segment(): void
    {
        $registry = new ErrorCodeRegistry();
        $registry->claimSegment('order', 10000, 10999);

        try {
            $registry->registerMany([
                10001 => 'In segment',
                20000 => 'Out of segment',
            ], 'order');
            $this->fail('Expected OutOfBoundsException was not thrown.');
        } catch (\OutOfBoundsException $e) {
            $this->assertStringContainsString('[20000]', $e->getMessage());
        }

        $this->assertFalse($registry->has(10001));
    }

    public function test_batch_registration_accepts_empty_array(): void
    {
        $registry = new ErrorCodeRegistry();
        $registry->register(10001, 'Existing');

        $registry->registerMany([]);

        $this->assertSame([10001 => 'Existing'], $registry->all());
    }
}
