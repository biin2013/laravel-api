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
}
