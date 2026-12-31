<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;

class MakeServiceCommandTest extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/laravel-api-service-' . uniqid();
        mkdir($this->tmp . '/app', 0777, true);
        $this->app->setBasePath($this->tmp . '/app');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tmp);

        parent::tearDown();
    }

    public function test_scaffolds_service_dto_and_test(): void
    {
        $this->artisan('api:service:make', ['name' => 'PlaceOrder'])
            ->assertSuccessful()
            ->expectsOutputToContain('Service [PlaceOrder] created.');

        $service = file_get_contents($this->tmp . '/app/app/Services/PlaceOrder.php');
        $this->assertStringContainsString('class PlaceOrder extends ApiService', $service);
        $this->assertStringContainsString('use App\Dtos\PlaceOrderInput;', $service);
        $this->assertStringContainsString('use Biin2013\LaravelApi\Services\ApiService;', $service);
        $this->assertStringContainsString('PlaceOrderInput $input', $service);

        $dto = file_get_contents($this->tmp . '/app/app/Dtos/PlaceOrderInput.php');
        $this->assertStringContainsString('namespace App\Dtos;', $dto);
        $this->assertStringContainsString('public static function fromRequest(Request $request): static', $dto);

        $test = file_get_contents($this->tmp . '/app/tests/Unit/Services/PlaceOrderTest.php');
        $this->assertStringContainsString('class PlaceOrderTest extends TestCase', $test);
    }

    public function test_nested_name_derives_namespace_and_dto(): void
    {
        $this->artisan('api:service:make', ['name' => 'Order\\PlaceOrder'])
            ->assertSuccessful();

        $service = file_get_contents($this->tmp . '/app/app/Services/Order/PlaceOrder.php');
        $this->assertStringContainsString('namespace App\Services\Order;', $service);
        $this->assertStringContainsString('use App\Dtos\Order\PlaceOrderInput;', $service);

        $dto = file_get_contents($this->tmp . '/app/app/Dtos/Order/PlaceOrderInput.php');
        $this->assertStringContainsString('namespace App\Dtos\Order;', $dto);

        $test = file_get_contents($this->tmp . '/app/tests/Unit/Services/Order/PlaceOrderTest.php');
        $this->assertStringContainsString('namespace Tests\Unit\Services\Order;', $test);
    }

    public function test_rejects_empty_name(): void
    {
        $this->artisan('api:service:make', ['name' => ''])
            ->expectsOutputToContain('service name must not be empty')
            ->assertFailed();
    }

    public function test_force_is_required_to_overwrite(): void
    {
        $this->artisan('api:service:make', ['name' => 'PlaceOrder'])->assertSuccessful();

        $this->artisan('api:service:make', ['name' => 'PlaceOrder'])
            ->expectsOutputToContain('already exist')
            ->assertFailed();
    }
}
