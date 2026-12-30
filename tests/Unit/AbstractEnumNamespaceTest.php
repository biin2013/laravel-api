<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Support\AbstractEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums\OrderStatusEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums\OrderTypeEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\OrderX\Enums\SomethingEnum as OrderXSomethingEnum;
use Biin2013\LaravelApi\Tests\Fixtures\Acme\Other\Enums\SomethingEnum as OtherSomethingEnum;
use Biin2013\LaravelApi\Tests\TestCase;

class AbstractEnumNamespaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('en');

        // Point the `order` namespace at this package's lang directory so the
        // bundled `enums/order_status.php` file resolves for the fixtures.
        $this->app->make('translation.loader')->addNamespace(
            'order',
            realpath(__DIR__ . '/../../lang')
        );
    }

    public function test_default_namespace_is_api_when_no_module_registered(): void
    {
        $this->assertSame('api', OrderStatusEnum::namespace());
    }

    public function test_module_root_namespace_resolves_to_module_name(): void
    {
        $this->registerModule('order', 'Biin2013\LaravelApi\Tests\Fixtures\Acme\Order');

        $this->assertSame('order', OrderStatusEnum::namespace());
    }

    public function test_full_translation_key_includes_module_name(): void
    {
        $this->registerModule('order', 'Biin2013\LaravelApi\Tests\Fixtures\Acme\Order');

        $this->assertSame('order::enums/order_status.paid', OrderStatusEnum::fullTranslationKey('PAID'));
    }

    public function test_module_name_resolves_translation(): void
    {
        $this->registerModule('order', 'Biin2013\LaravelApi\Tests\Fixtures\Acme\Order');

        $this->assertSame('Paid', OrderStatusEnum::label(2));
    }

    public function test_namespace_boundary_does_not_match_partial_segment(): void
    {
        $this->registerModule('order', 'Biin2013\LaravelApi\Tests\Fixtures\Acme\Order');

        // OrderX shares the `Acme\Order` text but is a different segment, so it
        // must not match the `Acme\Order` root namespace.
        $this->assertSame('api', OrderXSomethingEnum::namespace());
    }

    public function test_longest_root_namespace_wins(): void
    {
        $this->registerModule('acme', 'Biin2013\LaravelApi\Tests\Fixtures\Acme');
        $this->registerModule('order', 'Biin2013\LaravelApi\Tests\Fixtures\Acme\Order');

        $this->assertSame('order', OrderStatusEnum::namespace());
        $this->assertSame('acme', OtherSomethingEnum::namespace());
    }

    public function test_exact_class_name_matches_its_own_root_namespace(): void
    {
        $this->registerModule('exact', OrderStatusEnum::class);

        $this->assertSame('exact', OrderStatusEnum::namespace());
    }

    public function test_unregistered_enum_falls_back_to_api(): void
    {
        // OrderTypeEnum has no matching registered module, so it falls back to
        // the default `api` namespace.
        $this->assertSame('api', OrderTypeEnum::namespace());
    }

    private function registerModule(string $name, string $namespace): void
    {
        $this->app->make(ModuleManager::class)->register(
            new NamespaceStubModule($name, $namespace, self::$segment++)
        );
    }

    private static int $segment = 50000;
}

final class NamespaceStubModule implements ModuleInterface
{
    public function __construct(
        private string $name,
        private string $namespace,
        private int $segment,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function namespace(): string
    {
        return $this->namespace;
    }

    public function codeRange(): array
    {
        return ['start' => $this->segment * 1000, 'end' => $this->segment * 1000 + 999];
    }

    public function register(ModuleManager $manager): void
    {
    }

    public function boot(ModuleManager $manager): void
    {
    }
}
