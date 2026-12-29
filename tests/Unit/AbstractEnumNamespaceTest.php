<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Support\AbstractEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums\OrderStatusEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums\OrderTypeEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\OrderX\Enums\SomethingEnum as OrderXSomethingEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Other\Enums\SomethingEnum as OtherSomethingEnum;
use Biin2013\LaravelApi\Tests\TestCase;

class AbstractEnumNamespaceTest extends TestCase
{
    private const ORDER_PREFIX = 'Biin2013\\LaravelApi\\Tests\\Fixtures\\Acme\\Order\\';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('en');

        // Each test starts from a clean namespace registry, since it is static
        // and would otherwise leak registrations across test methods.
        AbstractEnum::forgetNamespaceRegistrations();

        // Point the `order` namespace at this package's lang directory so the
        // bundled `enums/order_status.php` file resolves for the fixtures.
        $this->app->make('translation.loader')->addNamespace(
            'order',
            realpath(__DIR__ . '/../../lang')
        );
    }

    public function test_default_namespace_is_api_when_no_prefix_registered(): void
    {
        $this->assertSame('api', OrderStatusEnum::namespace());
    }

    public function test_registered_prefix_resolves_namespace(): void
    {
        AbstractEnum::registerNamespace('order', self::ORDER_PREFIX);

        $this->assertSame('order', OrderStatusEnum::namespace());
    }

    public function test_full_translation_key_includes_namespace(): void
    {
        AbstractEnum::registerNamespace('order', self::ORDER_PREFIX);

        $this->assertSame('order::enums/order_status.paid', OrderStatusEnum::fullTranslationKey('PAID'));
    }

    public function test_registered_namespace_resolves_translation(): void
    {
        AbstractEnum::registerNamespace('order', self::ORDER_PREFIX);

        $this->assertSame('Paid', OrderStatusEnum::label(2));
    }

    public function test_prefix_boundary_does_not_match_partial_segment(): void
    {
        AbstractEnum::registerNamespace('order', self::ORDER_PREFIX);

        // OrderX shares the `Acme\Order` text but is a different segment, so it
        // must not match the `Acme\Order\` prefix.
        $this->assertSame('api', OrderXSomethingEnum::namespace());
    }

    public function test_longest_prefix_wins(): void
    {
        AbstractEnum::registerNamespace('acme', 'Biin2013\\LaravelApi\\Tests\\Fixtures\\Acme\\');
        AbstractEnum::registerNamespace('order', self::ORDER_PREFIX);

        $this->assertSame('order', OrderStatusEnum::namespace());
        $this->assertSame('acme', OtherSomethingEnum::namespace());
    }

    public function test_exact_class_name_matches_its_own_prefix(): void
    {
        AbstractEnum::registerNamespace('exact', OrderStatusEnum::class);

        $this->assertSame('exact', OrderStatusEnum::namespace());
    }

    public function test_empty_namespace_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AbstractEnum::registerNamespace('', self::ORDER_PREFIX);
    }

    public function test_empty_prefix_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AbstractEnum::registerNamespace('order', '');
    }

    public function test_unregistered_enum_falls_back_to_api(): void
    {
        // OrderTypeEnum has no matching registered prefix, so it falls back to
        // the default `api` namespace.
        $this->assertSame('api', OrderTypeEnum::namespace());
    }
}
