<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\ApiControllerContract;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Http\Controllers\ApiController;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class ActionControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/ct/array', ArrayController::class);
        Route::get('/ct/param/{id}', ParamController::class);
        Route::get('/ct/fail', FailController::class);
        Route::get('/ct/throw', ThrowController::class);
        Route::get('/ct/inject', InjectController::class);
        Route::get('/ct/dto', DtoController::class);
        Route::post('/ct/form', FormController::class);
        Route::get('/ct/raw', RawController::class);
        Route::get('/ct/no-handle', NoHandleController::class);
    }

    public function test_array_result_becomes_success_envelope(): void
    {
        $this->getJson('/ct/array')
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => 'ok', 'data' => ['id' => 1, 'name' => 'Keyboard']]);
    }

    public function test_route_parameter_is_injected_into_handle(): void
    {
        $this->getJson('/ct/param/42')->assertOk()->assertJson(['data' => ['id' => '42']]);
    }

    public function test_returned_failure_envelope_is_rendered(): void
    {
        $this->getJson('/ct/fail')
            ->assertOk()
            ->assertJson(['code' => 10001, 'message' => 'gone', 'data' => []]);
    }

    public function test_exception_from_handle_is_converted_to_envelope(): void
    {
        $this->getJson('/ct/throw')
            ->assertOk()
            ->assertJson(['code' => 10002, 'message' => 'boom', 'data' => ['x' => 1]]);
    }

    public function test_service_is_injected_into_handle(): void
    {
        $this->getJson('/ct/inject?name=Ada')
            ->assertOk()
            ->assertJson(['data' => ['greeting' => 'Hello Ada']]);
    }

    public function test_dto_with_from_request_is_injected(): void
    {
        $this->getJson('/ct/dto?q=php')
            ->assertOk()
            ->assertJson(['data' => ['q' => 'php']]);
    }

    public function test_form_request_is_validated_before_handle(): void
    {
        $this->postJson('/ct/form', ['name' => 'Ada'])
            ->assertOk()
            ->assertJson(['data' => ['name' => 'Ada']]);

        $this->postJson('/ct/form', [])
            ->assertOk()
            ->assertJson(['code' => HttpStatus::UNPROCESSABLE_ENTITY]);
    }

    public function test_rendered_response_passes_through(): void
    {
        $this->getJson('/ct/raw')->assertOk()->assertJson(['raw' => true]);
    }

    public function test_missing_handle_becomes_error_envelope(): void
    {
        $this->getJson('/ct/no-handle')
            ->assertJson(['code' => HttpStatus::INTERNAL_SERVER_ERROR]);
    }

    public function test_rebinding_contract_replaces_the_base_class_behaviour(): void
    {
        $this->app->bind(ApiControllerContract::class, CustomControllerContract::class);

        $this->getJson('/ct/array')
            ->assertOk()
            ->assertJson(['custom' => true, 'controller' => ArrayController::class]);
    }
}

/* ------------------------------- fixtures ------------------------------- */

class ArrayController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        return ['id' => 1, 'name' => 'Keyboard'];
    }
}

class ParamController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request, string $id): array
    {
        return ['id' => $id];
    }
}

class FailController extends ApiController
{
    public function handle(Request $request): ApiResponse
    {
        return $this->fail(10001, 'gone');
    }
}

class ThrowController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        throw ApiException::of(10002, ['x' => 1], 'boom');
    }
}

class Greeter
{
    public function greet(string $name): string
    {
        return 'Hello ' . $name;
    }
}

class InjectController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request, Greeter $greeter): array
    {
        return ['greeting' => $greeter->greet((string) $request->query('name', 'guest'))];
    }
}

class QueryDto
{
    public function __construct(public string $q)
    {
    }

    public static function fromRequest(Request $request): self
    {
        return new self((string) $request->query('q', ''));
    }
}

class DtoController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request, QueryDto $dto): array
    {
        return ['q' => $dto->q];
    }
}

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return ['name' => 'required'];
    }
}

class FormController extends ApiController
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request, StoreRequest $validated): array
    {
        return $validated->validated();
    }
}

class RawController extends ApiController
{
    public function handle(Request $request): Response
    {
        return response()->json(['raw' => true]);
    }
}

class NoHandleController extends ApiController
{
}

class CustomControllerContract implements ApiControllerContract
{
    public function execute(object $controller, Request $request): Response
    {
        return response()->json([
            'custom' => true,
            'controller' => get_class($controller),
        ]);
    }
}
