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

    public function test_scaffolds_service_dto_validator_and_tests(): void
    {
        $this->artisan('api:make-service', ['name' => 'PlaceOrder'])
            ->assertSuccessful()
            ->expectsOutputToContain('Service [PlaceOrder] created.');

        $service = file_get_contents($this->tmp . '/app/app/Services/PlaceOrder.php');
        $this->assertStringContainsString('class PlaceOrder extends ApiService', $service);
        $this->assertStringContainsString('use App\Dtos\PlaceOrderInput;', $service);
        $this->assertStringContainsString('use Biin2013\LaravelApi\Services\ApiService;', $service);
        $this->assertStringContainsString('PlaceOrderInput $input', $service);

        $dto = file_get_contents($this->tmp . '/app/app/Dtos/PlaceOrderInput.php');
        $this->assertStringContainsString('namespace App\Dtos;', $dto);
        $this->assertStringContainsString('use App\Validators\PlaceOrderValidator;', $dto);
        $this->assertStringContainsString('use Biin2013\LaravelApi\Contracts\InputContract;', $dto);
        $this->assertStringContainsString('final class PlaceOrderInput implements InputContract', $dto);
        $this->assertStringContainsString('public static function validator(): string', $dto);
        $this->assertStringContainsString('return PlaceOrderValidator::class;', $dto);
        $this->assertStringContainsString('public static function fromValidated(array $validated): static', $dto);

        $validator = file_get_contents($this->tmp . '/app/app/Validators/PlaceOrderValidator.php');
        $this->assertStringContainsString('namespace App\Validators;', $validator);
        $this->assertStringContainsString('use Biin2013\LaravelApi\Validation\ApiValidator;', $validator);
        $this->assertStringContainsString('final class PlaceOrderValidator extends ApiValidator', $validator);
        $this->assertStringContainsString('protected function rules(array $data): array', $validator);

        $test = file_get_contents($this->tmp . '/app/tests/Unit/Services/PlaceOrderTest.php');
        $this->assertStringContainsString('class PlaceOrderTest extends TestCase', $test);

        $validatorTest = file_get_contents($this->tmp . '/app/tests/Unit/Validators/PlaceOrderValidatorTest.php');
        $this->assertStringContainsString('use App\Validators\PlaceOrderValidator;', $validatorTest);
        $this->assertStringContainsString('class PlaceOrderValidatorTest extends TestCase', $validatorTest);
    }

    public function test_nested_name_derives_namespace_dto_and_validator(): void
    {
        $this->artisan('api:make-service', ['name' => 'Order\\PlaceOrder'])
            ->assertSuccessful();

        $service = file_get_contents($this->tmp . '/app/app/Services/Order/PlaceOrder.php');
        $this->assertStringContainsString('namespace App\Services\Order;', $service);
        $this->assertStringContainsString('use App\Dtos\Order\PlaceOrderInput;', $service);

        $dto = file_get_contents($this->tmp . '/app/app/Dtos/Order/PlaceOrderInput.php');
        $this->assertStringContainsString('namespace App\Dtos\Order;', $dto);
        $this->assertStringContainsString('use App\Validators\Order\PlaceOrderValidator;', $dto);

        $validator = file_get_contents($this->tmp . '/app/app/Validators/Order/PlaceOrderValidator.php');
        $this->assertStringContainsString('namespace App\Validators\Order;', $validator);

        $test = file_get_contents($this->tmp . '/app/tests/Unit/Services/Order/PlaceOrderTest.php');
        $this->assertStringContainsString('namespace Tests\Unit\Services\Order;', $test);

        $validatorTest = file_get_contents($this->tmp . '/app/tests/Unit/Validators/Order/PlaceOrderValidatorTest.php');
        $this->assertStringContainsString('namespace Tests\Unit\Validators\Order;', $validatorTest);
    }

    public function test_rejects_empty_name(): void
    {
        $this->artisan('api:make-service', ['name' => ''])
            ->expectsOutputToContain('service name must not be empty')
            ->assertFailed();
    }

    public function test_force_is_required_to_overwrite(): void
    {
        $this->artisan('api:make-service', ['name' => 'PlaceOrder'])->assertSuccessful();

        $this->artisan('api:make-service', ['name' => 'PlaceOrder'])
            ->expectsOutputToContain('already exist')
            ->assertFailed();

        $this->artisan('api:make-service', ['name' => 'PlaceOrder', '--force' => true])
            ->assertSuccessful();
    }

    public function test_existing_any_scaffolded_file_blocks_without_force(): void
    {
        mkdir($this->tmp . '/app/app/Validators', 0777, true);
        file_put_contents($this->tmp . '/app/app/Validators/PlaceOrderValidator.php', '<?php');

        $this->artisan('api:make-service', ['name' => 'PlaceOrder'])
            ->expectsOutputToContain('already exist')
            ->assertFailed();
    }
}
