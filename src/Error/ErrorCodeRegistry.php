<?php

namespace Biin2013\LaravelApi\Error;

use Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException;

/**
 * Registry mapping integer error codes to messages and owning modules.
 *
 * - A code can be registered only once (uniqueness enforced).
 * - A message can be overridden without re-registering the code.
 * - Modules claim non-overlapping segments; segment conflicts are rejected.
 */
class ErrorCodeRegistry
{
    /** @var array<int, string> code => message */
    protected array $messages = [];

    /** @var array<int, string> code => owner */
    protected array $owners = [];

    /** @var array<string, array{start: int, end: int}> module => segment */
    protected array $segments = [];

    /**
     * Register a code. Throws if the code already exists.
     */
    public function register(int $code, string $message, string $owner = 'framework'): void
    {
        if (array_key_exists($code, $this->messages)) {
            throw new DuplicateCodeException(
                sprintf(
                    'Error code [%d] is already registered by "%s"; cannot re-register by "%s".',
                    $code,
                    $this->owners[$code] ?? 'unknown',
                    $owner
                )
            );
        }

        $this->assertCodeAllowed($code, $owner);

        $this->messages[$code] = $message;
        $this->owners[$code] = $owner;
    }

    /**
     * Override the message of an existing code. Does not change owner/code.
     */
    public function override(int $code, string $message): void
    {
        if (!array_key_exists($code, $this->messages)) {
            throw new \OutOfBoundsException("Error code [{$code}] is not registered; cannot override.");
        }
        $this->messages[$code] = $message;
    }

    public function has(int $code): bool
    {
        return array_key_exists($code, $this->messages);
    }

    public function message(int $code): string
    {
        return $this->messages[$code] ?? (string) config('api.envelope.success_message', 'ok');
    }

    public function owner(int $code): ?string
    {
        return $this->owners[$code] ?? null;
    }

    /** @return array<int, string> */
    public function all(): array
    {
        ksort($this->messages);
        return $this->messages;
    }

    /** @return array<int, array{code: int, message: string, owner: string}> */
    public function detailed(): array
    {
        $rows = [];
        foreach ($this->all() as $code => $message) {
            $rows[] = [
                'code' => $code,
                'message' => $message,
                'owner' => $this->owners[$code] ?? 'unknown',
            ];
        }
        return $rows;
    }

    /**
     * Claim an inclusive error-code segment for a module.
     */
    public function claimSegment(string $module, int $start, int $end): void
    {
        if ($start < 0 || $end < $start) {
            throw new \InvalidArgumentException("Invalid segment [{$start}, {$end}] for module \"{$module}\".");
        }

        foreach ($this->segments as $other => $segment) {
            $otherStart = $segment['start'];
            $otherEnd = $segment['end'];
            if ($start <= $otherEnd && $otherStart <= $end) {
                throw new DuplicateCodeException(
                    sprintf(
                        'Module "%s" segment [%d, %d] overlaps with module "%s" segment [%d, %d].',
                        $module, $start, $end, $other, $otherStart, $otherEnd
                    )
                );
            }
        }

        $this->segments[$module] = ['start' => $start, 'end' => $end];
    }

    public function segment(string $module): ?array
    {
        return $this->segments[$module] ?? null;
    }

    /**
     * Resolve an HTTP status from configured ranges for a business code.
     */
    public function httpStatusFor(int $code): int
    {
        // Framework codes are standard HTTP statuses and map to themselves.
        if (\Biin2013\LaravelApi\Support\HttpStatus::isError($code)) {
            return $code;
        }

        // This package owns no other code ranges; everything else (including
        // business codes registered by modules) falls back to the default.
        return (int) config('api.http_status.default', 400);
    }

    protected function assertCodeAllowed(int $code, string $owner): void
    {
        $success = (int) config('api.error_segments.success', 0);
        if ($code === $success) {
            throw new \InvalidArgumentException("Error code [{$code}] is reserved for success.");
        }

        if ($owner === 'framework') {
            return;
        }

        $segment = $this->segments[$owner] ?? null;
        if ($segment !== null && ($code < $segment['start'] || $code > $segment['end'])) {
            throw new \OutOfBoundsException(
                sprintf('Error code [%d] is outside module "%s" segment [%d, %d].', $code, $owner, $segment['start'], $segment['end'])
            );
        }
    }
}
