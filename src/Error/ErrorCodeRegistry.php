<?php

namespace Biin2013\LaravelApi\Error;

use Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException;
use Biin2013\LaravelApi\Support\MessageTranslator;

/**
 * Registry mapping integer error codes to messages and owning modules.
 *
 * - A code can be registered only once (uniqueness enforced).
 * - A message can be overridden without re-registering the code.
 * - Modules claim non-overlapping segments; segment conflicts are rejected.
 */
class ErrorCodeRegistry
{
    /** @var array<int, string|array<string, mixed>> code => message definition */
    protected array $messages = [];

    /** @var array<int, string> code => owner */
    protected array $owners = [];

    /** @var array<string, array{start: int, end: int}> module => segment */
    protected array $segments = [];

    public function __construct(
        protected ?MessageTranslator $translator = null,
    ) {
    }

    /**
     * Register a code. Throws if the code already exists.
     *
     * @param string|array<string, mixed> $message
     */
    public function register(int $code, string|array $message, string $owner = 'api'): void
    {
        $this->assertCodeCanBeRegistered($code, $owner);

        $this->messages[$code] = $message;
        $this->owners[$code] = $owner;
    }

    /**
     * Register multiple codes at once, keyed by error code with message definitions as values.
     *
     * Every entry is validated (integer key, message definition, uniqueness, reserved
     * success code and module segment) before any code is stored, so a failed batch
     * leaves the registry unchanged.
     *
     * @param array<int|string, mixed> $definitions code => message
     */
    public function registerMany(array $definitions, string $owner = 'api'): void
    {
        $normalized = [];
        foreach ($definitions as $code => $message) {
            $normalizedCode = is_int($code) ? $code : filter_var($code, FILTER_VALIDATE_INT);
            if ($normalizedCode === false) {
                throw new \InvalidArgumentException(
                    sprintf('Invalid error code key [%s]; keys must be integers.', (string) $code)
                );
            }

            if (!is_string($message) && !is_array($message)) {
                throw new \InvalidArgumentException(
                    sprintf('Error message for code [%d] must be a string or an array.', $normalizedCode)
                );
            }

            $this->assertCodeCanBeRegistered($normalizedCode, $owner);
            $normalized[$normalizedCode] = $message;
        }

        foreach ($normalized as $code => $message) {
            $this->register($code, $message, $owner);
        }
    }

    /**
     * Override the message of an existing code. Does not change owner/code.
     *
     * @param string|array<string, mixed> $message
     */
    public function override(int $code, string|array $message): void
    {
        if (!array_key_exists($code, $this->messages)) {
            throw new \OutOfBoundsException("Error code [{$code}] is not registered; cannot override.");
        }
        $this->messages[$code] = $message;
    }

    /**
     * Override messages of multiple already-registered codes at once.
     *
     * Every entry is validated (integer key, message definition, existing code)
     * before any message is changed, so a failed batch leaves the registry
     * unchanged. Owners and code segments are not affected.
     *
     * @param array<int|string, mixed> $definitions code => message
     */
    public function overrideMany(array $definitions): void
    {
        $normalized = [];
        foreach ($definitions as $code => $message) {
            $normalizedCode = is_int($code) ? $code : filter_var($code, FILTER_VALIDATE_INT);
            if ($normalizedCode === false) {
                throw new \InvalidArgumentException(
                    sprintf('Invalid error code key [%s]; keys must be integers.', (string) $code)
                );
            }

            if (!is_string($message) && !is_array($message)) {
                throw new \InvalidArgumentException(
                    sprintf('Error message for code [%d] must be a string or an array.', $normalizedCode)
                );
            }

            if (!array_key_exists($normalizedCode, $this->messages)) {
                throw new \OutOfBoundsException("Error code [{$normalizedCode}] is not registered; cannot override.");
            }

            $normalized[$normalizedCode] = $message;
        }

        foreach ($normalized as $code => $message) {
            $this->override($code, $message);
        }
    }

    public function has(int $code): bool
    {
        return array_key_exists($code, $this->messages);
    }

    public function message(int $code, ?string $locale = null): string
    {
        $success = config('api.envelope.success_message', 'ok');

        return $this->translator()->translate(
            $this->definition($code) ?? (is_string($success) || is_array($success) ? $success : 'ok'),
            $locale
        );
    }

    /**
     * The raw message definition, before localization.
     *
     * Registered codes use their configured definition. Unregistered codes
     * fall back to the `api::errors.{code}` translation key when such a line
     * exists in the language files, so code-only errors need no registry entry.
     *
     * @return string|array<string, mixed>|null
     */
    public function definition(int $code): string|array|null
    {
        if (array_key_exists($code, $this->messages)) {
            return $this->messages[$code];
        }

        $key = 'api::errors.' . $code;

        return $this->translator()->has($key) ? $key : null;
    }

    public function owner(int $code): ?string
    {
        return $this->owners[$code] ?? null;
    }

    /** @return array<int, string> */
    public function all(?string $locale = null): array
    {
        ksort($this->messages);

        $messages = [];
        foreach ($this->messages as $code => $message) {
            $messages[$code] = $this->translator()->translate($message, $locale);
        }

        return $messages;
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

    /**
     * @return array{start: int, end: int}|null
     */
    public function segment(string $module): ?array
    {
        return $this->segments[$module] ?? null;
    }

    /**
     * Resolve an HTTP status from configured ranges for a business code.
     */
    public function httpStatusFor(int $code): int
    {
        // Api codes are standard HTTP statuses and map to themselves.
        if (\Biin2013\LaravelApi\Support\HttpStatus::isError($code)) {
            return $code;
        }

        // This package owns no other code ranges; everything else (including
        // business codes registered by modules) falls back to the default.
        return (int) config('api.http_status.default', 400);
    }

    protected function translator(): MessageTranslator
    {
        return $this->translator ??= app(MessageTranslator::class);
    }

    protected function assertCodeCanBeRegistered(int $code, string $owner): void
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
    }

    protected function assertCodeAllowed(int $code, string $owner): void
    {
        $success = (int) config('api.error_segments.success', 0);
        if ($code === $success) {
            throw new \InvalidArgumentException("Error code [{$code}] is reserved for success.");
        }

        if ($owner === 'api') {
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
