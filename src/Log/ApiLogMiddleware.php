<?php

namespace Biin2013\LaravelApi\Log;

use Biin2013\LaravelApi\Contracts\ApiLoggerInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs request/response metadata with sensitive-field masking and sampling.
 */
class ApiLogMiddleware
{
    public function __construct(
        protected ApiLoggerInterface $logger,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->enabled() || $this->excluded($request)) {
            return $next($request);
        }

        $traceId = $request->header('X-Trace-Id') ?? $this->traceId();
        $start = microtime(true);

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->write($request, null, $traceId, $start, $e);
            throw $e;
        }

        $this->write($request, $response, $traceId, $start);

        return $response;
    }

    protected function write(Request $request, ?Response $response, string $traceId, float $start, ?\Throwable $e = null): void
    {
        if (!$this->sampled($request)) {
            return;
        }

        $record = [
            'trace_id' => $traceId,
            'api' => $this->apiName($request),
            'method' => $request->method(),
            'path' => $request->path(),
            'ip' => $request->ip(),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'request_body' => $this->requestBody($request),
            'response_code' => $this->businessCode($response),
            'http_status' => $response?->getStatusCode() ?? 500,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'exception' => $e?->getMessage(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $this->logger->log($record);
    }

    /**
     * A stable name for the endpoint: route name, else URI template, else path.
     */
    protected function apiName(Request $request): string
    {
        $route = $request->route();
        if ($route === null) {
            return $request->path();
        }

        return (string) ($route->getName() ?: $route->uri());
    }

    protected function requestBody(Request $request): ?string
    {
        if (!config('api.log.include_request', true)) {
            return null;
        }
        $input = $request->all();
        $masked = $this->mask($input);
        return $this->truncate(json_encode($masked, JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mask(array $data): array
    {
        $sensitive = array_map(
            'strtolower',
            (array) config('api.log.sensitive_fields', [])
        );

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $data[$key] = '******';
            } elseif (is_array($value)) {
                $data[$key] = $this->mask($value);
            }
        }
        return $data;
    }

    protected function businessCode(?Response $response): ?int
    {
        if ($response === null) {
            return null;
        }
        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return null;
        }
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            return null;
        }
        $codeField = config('api.envelope.code_field', 'code');
        return isset($decoded[$codeField]) ? (int) $decoded[$codeField] : null;
    }

    protected function truncate(string $value): string
    {
        $max = (int) config('api.log.max_body_length', 4096);
        return strlen($value) > $max ? substr($value, 0, $max) . '…' : $value;
    }

    protected function enabled(): bool
    {
        return (bool) config('api.log.enabled', true);
    }

    protected function excluded(Request $request): bool
    {
        foreach ((array) config('api.log.exclude_paths', []) as $path) {
            if ($request->is(ltrim((string) $path, '/'))) {
                return true;
            }
        }
        return false;
    }

    protected function sampled(Request $request): bool
    {
        $rate = (float) config('api.log.sample_rate', 1.0);
        if ($rate >= 1.0) {
            return true;
        }
        if ($rate <= 0) {
            return false;
        }
        return mt_rand() / mt_getrandmax() < $rate;
    }

    protected function traceId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
