<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Tests\TestCase;

class ModuleTest extends TestCase
{
    public function test_module_registers_code_within_segment(): void
    {
        $manager = $this->app->make(ModuleManager::class);
        $module = new FakeModule('demo', 10000, 10999, 10001);

        $manager->register($module);

        $this->assertTrue($manager->has('demo'));
        $this->assertSame('demo', $this->app->make(\Biin2013\LaravelApi\Error\ErrorCodeRegistry::class)->owner(10001));
    }

    public function test_code_outside_segment_is_rejected(): void
    {
        $manager = $this->app->make(ModuleManager::class);
        $module = new FakeModule('demo', 10000, 10999, 20000);

        $this->expectException(\InvalidArgumentException::class);
        $manager->register($module);
    }

    public function test_overlapping_module_segments_are_rejected(): void
    {
        $manager = $this->app->make(ModuleManager::class);

        $manager->register(new FakeModule('a', 10000, 10999, 10001));

        $this->expectException(\Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException::class);
        $manager->register(new FakeModule('b', 10500, 11500, 10501));
    }
}

class FakeModule implements ModuleInterface
{
    public bool $booted = false;

    public function __construct(
        protected string $name,
        protected int $start,
        protected int $end,
        protected int $code,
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
        $manager->registerCode($this->name, $this->code, 'Demo error');
    }

    public function boot(ModuleManager $manager): void
    {
        $this->booted = true;
    }
}
