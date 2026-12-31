<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Contracts\ApiControllerContract;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Response\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Business-facing single-action controller base class.
 *
 * This class is only a thin shell: __invoke() delegates the whole pipeline to
 * ApiControllerContract. Subclasses implement handle() and write business
 * logic; everything about receiving and responding is defined by the contract
 * implementation, which can be replaced globally via the container.
 *
 * <code>
 * final class ShowGoodsController extends ApiController
 * {
 *     public function handle(Request $request, string $id): array
 *     {
 *         return ['id' => $id, 'name' => 'Keyboard'];
 *     }
 * }
 *
 * Route::get('/goods/{id}', ShowGoodsController::class);
 * </code>
 */
abstract class ApiController
{
    /**
     * The only entry point the router sees. Final so the pipeline cannot be
     * bypassed; extend the contract implementation instead.
     */
    final public function __invoke(Request $request): Response
    {
        return app(ApiControllerContract::class)->execute($this, $request);
    }

    protected function factory(): ResponseFactory
    {
        return app(ResponseFactory::class);
    }

    /**
     * Build a success envelope without rendering it.
     */
    protected function success(mixed $data = null, string|array|null $message = null): ApiResponse
    {
        return $this->factory()->success($data, $message);
    }

    /**
     * Build a failure envelope. Message is taken from the error-code registry
     * when omitted.
     */
    protected function fail(int $code, string|array|null $message = null, mixed $data = null): ApiResponse
    {
        return $this->factory()->fail($code, $message, $data);
    }

    /**
     * Validate input inside handle(); failures become code 422 with errors data.
     *
     * @deprecated Declare input rules in a dedicated Validator class and type
     *             the handle() parameter against an InputContract DTO instead;
     *             the pipeline validates and injects it automatically.
     *
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules, array $messages = [], array $attributes = []): array
    {
        return Validator::make($request->all(), $rules, $messages, $attributes)->validate();
    }
}
