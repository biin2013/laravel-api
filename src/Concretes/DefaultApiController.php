<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiControllerContract;
use Biin2013\LaravelApi\Contracts\InputContract;
use Biin2013\LaravelApi\Contracts\InputValidatorContract;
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
        $routeParameters = $this->routeParameters($request);
        $parameters = $routeParameters;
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

            // Validated input: merge route parameters over request input
            // (route parameters win), run the declared validator, then build
            // the DTO from the whitelisted result.
            if (is_subclass_of($class, InputContract::class)) {
                $parameters[$name] = $this->resolveValidatedInput($class, $request, $routeParameters);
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
     * Resolve an InputContract DTO through its validator.
     *
     * Route parameters are merged over query + body input so the route value
     * wins on collision; path identifiers therefore cannot be overridden by
     * the request body, and validators see a single uniform data set.
     *
     * @param  class-string<InputContract>  $class
     * @param  array<string, mixed>  $routeParameters
     */
    protected function resolveValidatedInput(string $class, Request $request, array $routeParameters): InputContract
    {
        $validatorClass = $class::validator();

        if (! class_exists($validatorClass)) {
            throw new LogicException("Input [{$class}] declares an unknown validator [{$validatorClass}].");
        }

        $validator = app($validatorClass);

        if (! $validator instanceof InputValidatorContract) {
            throw new LogicException(
                "Validator [{$validatorClass}] for input [{$class}] must implement " . InputValidatorContract::class . '.'
            );
        }

        $data = $routeParameters + $request->all();

        return $class::fromValidated($validator->validate($data));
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
