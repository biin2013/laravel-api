<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiControllerContract;
use Biin2013\LaravelApi\Error\Handler as ApiHandler;
use Biin2013\LaravelApi\Response\ApiResponse;
use Biin2013\LaravelApi\Response\ResponseFactory;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Default implementation of the controller base-class contract.
 *
 * Receiving, exception conversion and responding are all encapsulated here as
 * protected steps; a replacement implementation can override any of them
 * without touching business controllers.
 */
class DefaultApiController implements ApiControllerContract
{
    public function execute(object $controller, Request $request): Response
    {
        return $this->respond($this->callHandle($controller, $request), $request);
    }

    /* ------------------------------------------------------------------ *
     * Receiving
     * ------------------------------------------------------------------ */

    protected function callHandle(object $controller, Request $request): mixed
    {
        try {
            if (! method_exists($controller, 'handle')) {
                throw new LogicException(get_class($controller) . ' must implement a handle() method.');
            }

            $handler = new ReflectionMethod($controller, 'handle');

            return app()->call([$controller, 'handle'], $this->resolveInput($request, $handler));
        } catch (Throwable $e) {
            return $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveInput(Request $request, ReflectionMethod $handler): array
    {
        $parameters = $this->routeParameters($request);
        $parameters['request'] = $request;

        foreach ($handler->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (array_key_exists($name, $parameters)) {
                continue;
            }

            $type = $parameter->getType();
            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $class = $type->getName();

            // FormRequest: resolved by the container, which validates it.
            if (is_subclass_of($class, FormRequest::class)) {
                continue;
            }

            // DTO convention: public static fromRequest(Request $request): static
            if (method_exists($class, 'fromRequest')) {
                $parameters[$name] = $class::fromRequest($request);
            }
        }

        return $parameters;
    }

    /**
     * @return array<string, mixed>
     */
    protected function routeParameters(Request $request): array
    {
        $route = $request->route();

        return $route ? $route->parameters() : [];
    }

    /* ------------------------------------------------------------------ *
     * Responding
     * ------------------------------------------------------------------ */

    protected function respond(mixed $result, Request $request): Response
    {
        if ($result instanceof Throwable) {
            return app(ApiHandler::class)->render($request, $result);
        }

        if ($result instanceof Responsable) {
            return $result->toResponse($request);
        }

        if ($result instanceof Response) {
            return $result;
        }

        if ($result instanceof ApiResponse) {
            return $this->factory()->render($result);
        }

        return $this->factory()->ok($result);
    }

    protected function factory(): ResponseFactory
    {
        return app(ResponseFactory::class);
    }
}
