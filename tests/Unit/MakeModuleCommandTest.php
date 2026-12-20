<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;

class MakeModuleCommandTest extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/laravel-api-module-' . uniqid();
        mkdir($this->tmp . '/app', 0777, true);
        $this->app->setBasePath($this->tmp . '/app');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tmp);

        parent::tearDown();
    }

    public function test_start_is_required_argument(): void
    {
        $this->expectException(\Symfony\Component\Console\Exception\RuntimeException::class);

        $this->artisan('api:module:make', ['name' => 'Order']);
    }

    public function test_count_defaults_to_1000_codes(): void
    {
        $this->artisan('api:module:make', ['name' => 'Order', 'start' => '10000'])
            ->expectsOutputToContain('Error-code segment: [10000, 10999]')
            ->assertSuccessful();

        $module = file_get_contents($this->tmp . '/laravel-api-module-order/src/OrderModule.php');

        $this->assertStringContainsString("return ['start' => 10000, 'end' => 10999];", $module);
        $this->assertStringContainsString("registerCode(\$this->name(), 10000, 'Order operation failed');", $module);
    }

    public function test_explicit_count_is_used(): void
    {
        $this->artisan('api:module:make', ['name' => 'Order', 'start' => '20000', 'count' => '500'])
            ->expectsOutputToContain('Error-code segment: [20000, 20499]')
            ->assertSuccessful();

        $module = file_get_contents($this->tmp . '/laravel-api-module-order/src/OrderModule.php');

        $this->assertStringContainsString("return ['start' => 20000, 'end' => 20499];", $module);
    }

    public function test_rejects_invalid_segments(): void
    {
        $dir = $this->tmp . '/laravel-api-module-order';

        $this->artisan('api:module:make', ['name' => 'Order', 'start' => '999'])
            ->expectsOutputToContain('start code must be 1000 or above')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($dir);

        $this->artisan('api:module:make', ['name' => 'Order', 'start' => '10000', 'count' => '0'])
            ->expectsOutputToContain('count of error codes must be 1 or above')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($dir);

        $this->artisan('api:module:make', ['name' => 'Order', 'start' => 'abc'])
            ->expectsOutputToContain('must be a non-negative integer')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($dir);
    }
}
