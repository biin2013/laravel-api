<?php

namespace Biin2013\LaravelApi\Auth\Services;

use Biin2013\LaravelApi\Auth\Exceptions\DuplicateLoginMethodException;
use Biin2013\LaravelApi\Contracts\LoginMethodInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Support\HttpStatus;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Registry of login methods available to POST /auth/token.
 *
 * Precedence: built-in `password` -> config `api.auth.methods` -> module
 * providers / runtime registration. Later registrations can replace existing
 * ones with $override = true, which is how a business module switches an
 * authentication implementation without modifying the core package.
 */
class LoginMethodManager
{
    /** @var array<string, LoginMethodInterface> */
    protected array $methods = [];

    /** @var list<string>|null */
    protected ?array $allowed = null;

    protected string $default = 'password';

    public function __construct(
        protected Application $app,
    ) {
    }

    /**
     * Register a login method instance or class name.
     *
     * @param LoginMethodInterface|string $method Instance or class name implementing LoginMethodInterface.
     * @param string|null $name Optional name override (used for config map keys).
     */
    public function register(
        LoginMethodInterface|string $method,
        bool $override = false,
        ?string $name = null,
    ): LoginMethodInterface {
        $instance = $this->instantiate($method);
        $key = $this->normalizeName($name ?? $instance->name());

        if (isset($this->methods[$key]) && !$override) {
            throw new DuplicateLoginMethodException("Login method \"{$key}\" is already registered.");
        }

        return $this->methods[$key] = $instance;
    }

    /**
     * Replace a possibly existing login method.
     *
     * @param LoginMethodInterface|string $method
     */
    public function replace(LoginMethodInterface|string $method, ?string $name = null): LoginMethodInterface
    {
        return $this->register($method, override: true, name: $name);
    }

    /**
     * Resolve a method by name, rejecting unknown or disabled methods with a
     * standard 400 ApiException.
     */
    public function get(string $name): LoginMethodInterface
    {
        try {
            $key = $this->normalizeName($name);
        } catch (InvalidArgumentException) {
            throw ApiException::of(
                HttpStatus::BAD_REQUEST,
                [],
                'api::messages.unsupported_login_method'
            );
        }

        if (!$this->isAllowed($key) || !isset($this->methods[$key])) {
            throw ApiException::of(
                HttpStatus::BAD_REQUEST,
                ['method' => $key],
                'api::messages.unsupported_login_method'
            );
        }

        return $this->methods[$key];
    }

    /**
     * Resolve the requested method name, falling back to the default when
     * the request does not specify one.
     */
    public function resolve(?string $name): LoginMethodInterface
    {
        $name = $name === null ? '' : trim($name);

        return $this->get($name === '' ? $this->default : $name);
    }

    /**
     * Resolve the login method from HTTP input.
     *
     * The route parameter wins; otherwise the configured method field in the
     * input data selects the method. A non-string field value is rejected with
     * 400 rather than surfacing as a validation error, preserving the
     * historical "unsupported login method" contract.
     *
     * @param  array<string, mixed>  $data
     */
    public function resolveFromInput(array $data, ?string $routeMethod = null): LoginMethodInterface
    {
        if ($routeMethod !== null) {
            return $this->resolve($routeMethod);
        }

        $field = config('api.auth.method_field', 'method');
        $value = $data[is_string($field) && $field !== '' ? $field : 'method'] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw ApiException::of(
                HttpStatus::BAD_REQUEST,
                [],
                'api::messages.unsupported_login_method'
            );
        }

        return $this->resolve($value);
    }

    public function has(string $name): bool
    {
        try {
            $key = $this->normalizeName($name);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $this->isAllowed($key) && isset($this->methods[$key]);
    }

    public function isAllowed(string $name): bool
    {
        try {
            $key = $this->normalizeName($name);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $this->allowed === null || in_array($key, $this->allowed, true);
    }

    /** @return array<string, LoginMethodInterface> */
    public function all(): array
    {
        return $this->methods;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->methods);
    }

    public function default(): string
    {
        return $this->default;
    }

    public function setDefault(string $name): void
    {
        $this->default = $this->normalizeName($name);
    }

    /**
     * Restrict the methods that may be selected by requests (null = all).
     *
     * @param array<int, string>|null $names
     */
    public function allow(?array $names): void
    {
        $this->allowed = $names === null
            ? null
            : array_map(fn (string $name): string => $this->normalizeName($name), array_values($names));
    }

    protected function instantiate(LoginMethodInterface|string $method): LoginMethodInterface
    {
        if ($method instanceof LoginMethodInterface) {
            return $method;
        }

        if (!class_exists($method) || !is_subclass_of($method, LoginMethodInterface::class)) {
            throw new InvalidArgumentException(
                "Login method [{$method}] must implement " . LoginMethodInterface::class
            );
        }

        return $this->app->make($method);
    }

    protected function normalizeName(string $name): string
    {
        $name = strtolower(trim($name));

        if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $name)) {
            throw new InvalidArgumentException("Invalid login method name [{$name}].");
        }

        return $name;
    }
}
