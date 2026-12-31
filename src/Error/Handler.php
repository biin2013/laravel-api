<?php

namespace Biin2013\LaravelApi\Error;

use Biin2013\LaravelApi\Response\ResponseFactory;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Converts any throwable into the standard envelope. Host apps may extend
 * this class or bind their own handler; the rendering path stays identical.
 */
class Handler
{
    public function __construct(
        protected ResponseFactory $factory,
    ) {
    }

    public function render(Request $request, Throwable $e): \Illuminate\Http\Response
    {
        [$code, $message, $data, $status] = $this->resolve($e);

        $response = $this->factory->envelope($code, $message, $data, $status);

        return $this->factory->render($response);
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>|null, 2: array<string, mixed>, 3: ?int}
     */
    protected function resolve(Throwable $e): array
    {
        if ($e instanceof ApiException) {
            $definition = $e->messageDefinition();

            return [
                $e->errorCode(),
                $definition === null || $definition === '' ? null : $definition,
                $e->payload(),
                $e->status(),
            ];
        }

        $map = config('api.exception_map', []);
        $code = $this->codeFor($e, $map);
        $data = [];

        if ($e instanceof ValidationException) {
            $data = ['errors' => $e->errors()];
            $message = $this->firstValidationMessage($e);
        } else {
            // Mapped exceptions (401/404/403/...) use the localized registry
            // message even in debug mode. Only truly unmapped throwables leak
            // their raw message, which is a developer detail, not an API text.
            $message = $this->exposeDetails() && !$this->isMappedException($e, $map)
                ? $e->getMessage()
                : null;
        }

        return [$code, $message, $data, $this->statusFor($e)];
    }

    /**
     * @param array<string, int|string> $map
     */
    protected function codeFor(Throwable $e, array $map): int
    {
        foreach ($map as $class => $code) {
            if (is_a($e, (string) $class)) {
                return (int) $code;
            }
        }
        return (int) config('api.exception_map.' . Throwable::class, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Whether the exception matched an explicit entry in exception_map
     * (the Throwable fallback does not count).
     */
    /**
     * @param array<string, int|string> $map
     */
    protected function isMappedException(Throwable $e, array $map): bool
    {
        foreach ($map as $class => $code) {
            if ($class === Throwable::class) {
                continue;
            }
            if (is_a($e, (string) $class)) {
                return true;
            }
        }
        return false;
    }

    protected function statusFor(Throwable $e): ?int
    {
        if ($e instanceof ValidationException) {
            return HttpStatus::UNPROCESSABLE_ENTITY;
        }

        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode();
        }
        return null;
    }

    protected function firstValidationMessage(ValidationException $e): ?string
    {
        foreach ($e->errors() as $messages) {
            if (!empty($messages)) {
                return (string) $messages[0];
            }
        }
        return null;
    }

    protected function exposeDetails(): bool
    {
        return (bool) config('app.debug', false);
    }
}
