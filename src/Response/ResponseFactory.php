<?php

namespace Biin2013\LaravelApi\Response;

use Biin2013\LaravelApi\Contracts\ResponseInterface;
use Biin2013\LaravelApi\Concretes\JsonResponse;
use Biin2013\LaravelApi\Concretes\XmlResponse;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Support\MessageTranslator;
use Illuminate\Http\Response;

/**
 * Central factory behind the Resp facade and helper functions.
 */
class ResponseFactory
{
    public function __construct(
        protected ErrorCodeRegistry $errors,
        protected ?MessageTranslator $translator = null,
    ) {
    }

    /**
     * Build an envelope without rendering it.
     *
     * @param string|array<string, mixed>|null $message
     */
    public function envelope(
        int $code,
        string|array|null $message = null,
        mixed $data = null,
        ?int $httpStatus = null,
    ): ApiResponse {
        $successCode = (int) config('api.envelope.success_code', 0);

        if ($message === null) {
            $success = config('api.envelope.success_message', 'ok');
            $successMessage = is_string($success) || is_array($success) ? $success : 'ok';
            $message = $code === $successCode
                ? $successMessage
                : ($this->errors->definition($code) ?? $successMessage);
        }

        // Translation keys and locale => message arrays are accepted for both
        // configured and caller-supplied messages. Plain strings pass through.
        $message = $this->translator()->translate($message);

        if ($data === null) {
            $data = config('api.envelope.empty_data', []);
        }
        $data = $this->normalizeData($data);

        // A fixed status forces every response (success or failure) to the
        // same HTTP status, so error categories are expressed by `code` only.
        // Explicit statuses passed by callers are ignored in this mode.
        $fixed = config('api.http_status.fixed');
        if ($fixed !== null) {
            $httpStatus = (int) $fixed;
        } elseif ($httpStatus === null) {
            $httpStatus = $code === $successCode
                ? (int) config('api.http_status.success', 200)
                : $this->errors->httpStatusFor($code);
        }

        return new ApiResponse($code, $message, $data, $httpStatus);
    }

    /**
     * @param string|array<string, mixed>|null $message
     */
    public function success(mixed $data = null, string|array|null $message = null, ?int $httpStatus = null): ApiResponse
    {
        return $this->envelope((int) config('api.envelope.success_code', 0), $message, $data, $httpStatus);
    }

    /**
     * @param string|array<string, mixed>|null $message
     */
    public function fail(int $code, string|array|null $message = null, mixed $data = null, ?int $httpStatus = null): ApiResponse
    {
        return $this->envelope($code, $message, $data, $httpStatus);
    }

    /**
     * Render an envelope into an HTTP response using the configured renderer.
     */
    public function render(ApiResponse $response, ?string $format = null): Response
    {
        return $this->renderer($format)->render($response);
    }

    /**
     * Success shortcut that renders directly.
     *
     * @param string|array<string, mixed>|null $message
     */
    public function ok(mixed $data = null, string|array|null $message = null): Response
    {
        return $this->render($this->success($data, $message));
    }

    /**
     * Failure shortcut that renders directly.
     *
     * @param string|array<string, mixed>|null $message
     */
    public function error(int $code, string|array|null $message = null, mixed $data = null): Response
    {
        return $this->render($this->fail($code, $message, $data));
    }

    protected function renderer(?string $format = null): ResponseInterface
    {
        $format ??= (string) config('api.format', 'json');

        return match ($format) {
            'json', '' => new JsonResponse(),
            'xml' => new XmlResponse(),
            default => $this->resolveCustomRenderer($format),
        };
    }

    protected function resolveCustomRenderer(string $format): ResponseInterface
    {
        // Allow a class name, a container binding, or a named binding api.renderer.<name>.
        if (class_exists($format) && is_subclass_of($format, ResponseInterface::class)) {
            return app($format);
        }

        $binding = 'api.renderer.' . $format;
        if (app()->bound($binding)) {
            return app($binding);
        }

        return new JsonResponse();
    }

    protected function translator(): MessageTranslator
    {
        return $this->translator ??= app(MessageTranslator::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function normalizeData(mixed $data): array
    {
        if ($data === null) {
            return [];
        }
        if (is_array($data)) {
            return $data;
        }
        if (is_object($data) && method_exists($data, 'toArray')) {
            return $data->toArray();
        }
        return ['value' => $data];
    }
}
