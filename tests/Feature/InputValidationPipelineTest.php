<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\InputContract;
use Biin2013\LaravelApi\Http\Controllers\ApiController;
use Biin2013\LaravelApi\Tests\TestCase;
use Biin2013\LaravelApi\Validation\ApiValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class InputValidationPipelineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/iv/greet', GreetingController::class);
        Route::put('/iv/items/{id}', ItemController::class);
        Route::post('/iv/conditional/{mode}', ConditionalController::class);
        Route::post('/iv/broken', BrokenController::class);
        Route::post('/iv/non-validator', NonValidatorController::class);
    }

    public function test_input_dto_is_validated_and_injected_into_handle(): void
    {
        $this->postJson('/iv/greet', ['name' => '  Ada  ', 'age' => '30', 'role' => 'admin'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['name' => 'Ada', 'age' => 30]]);
    }

    public function test_validation_failure_returns_422_with_errors_data(): void
    {
        $response = $this->postJson('/iv/greet', ['name' => 'A']);

        $response->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['code', 'message', 'data' => ['errors' => ['name', 'age']]]);

        $this->assertNotEmpty($response->json('message'));
    }

    public function test_validated_output_is_whitelisted_to_declared_fields(): void
    {
        $validator = new GreetingValidator();

        $validated = $validator->validate(
            ['name' => ' Ada ', 'age' => '30', 'role' => 'admin']
        );

        $this->assertSame(['name' => 'Ada', 'age' => '30'], $validated);
        $this->assertArrayNotHasKey('role', $validated);
    }

    public function test_route_parameters_are_merged_into_validated_input(): void
    {
        // The route parameter satisfies the required `id` rule and reaches
        // the DTO; undeclared body fields are still dropped.
        $this->putJson('/iv/items/7', ['name' => '  Desk  ', 'extra' => 'x'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['id' => 7, 'name' => 'Desk']]);
    }

    public function test_route_parameters_win_over_request_input_with_same_key(): void
    {
        // Body tries to override the path identifier (including nulling it):
        // the route value wins, so validation passes and the DTO holds 7.
        $this->putJson('/iv/items/7', ['id' => '999', 'name' => 'Desk'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['id' => 7, 'name' => 'Desk']]);

        $this->putJson('/iv/items/7', ['id' => null, 'name' => 'Desk'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['id' => 7, 'name' => 'Desk']]);
    }

    public function test_route_parameters_are_validated_like_any_other_field(): void
    {
        $this->putJson('/iv/items/abc', ['name' => 'Desk'])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['id']]]);
    }

    public function test_conditional_rules_read_merged_route_parameters(): void
    {
        // Route mode=strict requires q; a body mode=loose cannot relax it.
        $this->postJson('/iv/conditional/strict', ['extra' => 'x'])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['q']]]);

        $this->postJson('/iv/conditional/strict', ['q' => 'ok', 'mode' => 'loose'])
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'data' => ['mode' => 'strict', 'data' => ['q' => 'ok']],
            ]);

        $this->postJson('/iv/conditional/loose', ['extra' => 'x'])
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'data' => ['mode' => 'loose', 'data' => ['q' => '']],
            ]);
    }

    public function test_unknown_validator_is_a_configuration_error_not_a_fallback(): void
    {
        $response = $this->postJson('/iv/broken', ['name' => 'Ada']);

        $response->assertOk()
            ->assertJsonPath('code', 500);

        $this->assertStringContainsString('unknown validator', (string) $response->json('message'));
    }

    public function test_validator_must_implement_contract(): void
    {
        $response = $this->postJson('/iv/non-validator', []);

        $response->assertOk()
            ->assertJsonPath('code', 500);

        $this->assertStringContainsString('must implement', (string) $response->json('message'));
    }
}

/* ------------------------------- fixtures ------------------------------- */

final class GreetingInput implements InputContract
{
    public function __construct(
        public readonly string $name,
        public readonly int $age,
    ) {
    }

    public static function validator(): string
    {
        return GreetingValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static(
            name: (string) $validated['name'],
            age: (int) $validated['age'],
        );
    }
}

class GreetingValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        return [
            'name' => ['required', 'string', 'min:2'],
            'age' => ['required', 'integer'],
        ];
    }

    protected function prepare(array $data): array
    {
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }
}

class GreetingController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(GreetingInput $input): array
    {
        return ['name' => $input->name, 'age' => $input->age];
    }
}

final class ItemInput implements InputContract
{
    public function __construct(
        public readonly int $id,
        public readonly ?string $name,
    ) {
    }

    public static function validator(): string
    {
        return ItemValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static(
            id: (int) $validated['id'],
            name: isset($validated['name']) ? (string) $validated['name'] : null,
        );
    }
}

class ItemValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        return [
            'id' => ['required', 'integer'],
            'name' => ['sometimes', 'nullable', 'string'],
        ];
    }
}

class ItemController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(ItemInput $input): array
    {
        return ['id' => $input->id, 'name' => $input->name];
    }
}

final class ConditionalInput implements InputContract
{
    public function __construct(
        public readonly string $q,
    ) {
    }

    public static function validator(): string
    {
        return ConditionalValidator::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static((string) ($validated['q'] ?? ''));
    }
}

class ConditionalValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        $strict = ($data['mode'] ?? null) === 'strict';

        return [
            'q' => $strict ? ['required', 'string'] : ['sometimes', 'nullable', 'string'],
        ];
    }
}

class ConditionalController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(string $mode, ConditionalInput $input): array
    {
        return ['mode' => $mode, 'data' => get_object_vars($input)];
    }
}

final class BrokenInput implements InputContract
{
    public function __construct(
        public readonly string $name = 'from-request',
    ) {
    }

    public static function validator(): string
    {
        // @phpstan-ignore return.type
        return 'App\\Missing\\NoSuchValidator';
    }

    public static function fromValidated(array $validated): static
    {
        return new static('from-validated');
    }

    /**
     * Legacy factory deliberately returning a value: the InputContract path
     * must win, so the configuration error surfaces instead of this fallback.
     */
    public static function fromRequest(Request $request): self
    {
        return new self('from-request');
    }
}

class BrokenController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(BrokenInput $input): array
    {
        return ['name' => $input->name];
    }
}

final class NonValidatorInput implements InputContract
{
    public static function validator(): string
    {
        // @phpstan-ignore return.type
        return \stdClass::class;
    }

    public static function fromValidated(array $validated): static
    {
        return new static();
    }
}

class NonValidatorController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(NonValidatorInput $input): array
    {
        return [];
    }
}
