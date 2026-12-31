<?php

namespace Biin2013\LaravelApi\Module;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Contracts\LoginMethodInterface;
use Biin2013\LaravelApi\Contracts\LoginMethodProviderInterface;
use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Error\Exceptions\DuplicateCodeException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Coordinates module registration, code-segment claiming and boot.
 */
class ModuleManager
{
    /** @var array<string, ModuleInterface> */
    protected array $modules = [];

    /** @var array<string, class-string> module => error-code constants interface */
    protected array $errorCodeInterfaces = [];

    protected bool $booted = false;

    public function __construct(
        protected Application $app,
        protected ErrorCodeRegistry $errors,
    ) {
    }

    /**
     * Register a module instance or class name.
     */
    public function register(ModuleInterface|string $module): ModuleInterface
    {
        if (is_string($module)) {
            if (!class_exists($module) || !is_subclass_of($module, ModuleInterface::class)) {
                throw new InvalidArgumentException("Module class [{$module}] must implement " . ModuleInterface::class);
            }
            $module = $this->app->make($module);
        }

        $name = $module->name();
        if (isset($this->modules[$name])) {
            throw new InvalidArgumentException("Module \"{$name}\" is already registered.");
        }

        $range = $module->codeRange();
        $this->validateRange($range);
        $this->errors->claimSegment($name, $range['start'], $range['end']);

        $module->register($this);
        $this->modules[$name] = $module;

        if ($module instanceof LoginMethodProviderInterface) {
            foreach ($module->loginMethods() as $methodName => $method) {
                $this->registerLoginMethod($method, override: true, name: $methodName);
            }
        }

        // If boot has already run (late module package), boot this one now.
        if ($this->booted) {
            $module->boot($this);
        }

        return $module;
    }

    /**
     * Register a login method contributed by a module (or anywhere at runtime).
     *
     * @param LoginMethodInterface|string $method
     */
    public function registerLoginMethod(
        LoginMethodInterface|string $method,
        bool $override = false,
        ?string $name = null,
    ): LoginMethodInterface {
        return $this->app->make(LoginMethodManager::class)->register($method, $override, $name);
    }

    public function has(string $name): bool
    {
        return isset($this->modules[$name]);
    }

    public function get(string $name): ModuleInterface
    {
        return $this->modules[$name] ?? throw new InvalidArgumentException("Module \"{$name}\" is not registered.");
    }

    /**
     * Resolve the module owning the given FQCN by matching its root namespace
     * (`ModuleInterface::namespace()`) against the class name. When several
     * modules match, the one with the longest root namespace wins.
     *
     * Used by AbstractEnum to map an enum subclass to its module's translation
     * namespace without per-enum configuration.
     */
    public function findByNamespace(string $fqcn): ?ModuleInterface
    {
        $match = null;

        foreach ($this->modules as $module) {
            $root = rtrim($module->namespace(), '\\');

            if ($root === '' || $fqcn === $root || str_starts_with($fqcn, $root . '\\')) {
                if ($match === null || strlen($root) > strlen(rtrim($match->namespace(), '\\'))) {
                    $match = $module;
                }
            }
        }

        return $match;
    }

    /** @return array<string, ModuleInterface> */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * Register an error code on behalf of a module, scoped to its segment.
     *
     * @param string|array<string, mixed> $message
     */
    public function registerCode(string $module, int $code, string|array $message): void
    {
        $this->assertCodeInModuleSegment($module, $code);

        $this->errors->register($code, $message, $module);
    }

    /**
     * Register every integer constant of an error-code interface for a module.
     *
     * Constant names become snake_case translation keys under $messagePrefix,
     * e.g. ORDER_NOT_FOUND => "order::errors.order_not_found". All constants
     * are validated before any is written, so a failure leaves the registry
     * unchanged. The interface FQCN is recorded for `api:error-codes:generate`.
     *
     * @param class-string $constantsInterface
     */
    public function registerCodeConstants(string $module, string $constantsInterface, string $messagePrefix): void
    {
        if (!interface_exists($constantsInterface)) {
            throw new InvalidArgumentException("Error-code constants interface [{$constantsInterface}] does not exist.");
        }

        $definitions = [];
        foreach ((new \ReflectionClass($constantsInterface))->getConstants() as $name => $code) {
            if (!is_int($code)) {
                throw new InvalidArgumentException(
                    sprintf('Constant [%s] in [%s] must be an integer.', (string) $name, $constantsInterface)
                );
            }

            if (array_key_exists($code, $definitions)) {
                throw new DuplicateCodeException(
                    sprintf('Error code [%d] is declared more than once in [%s].', $code, $constantsInterface)
                );
            }

            $this->assertCodeInModuleSegment($module, $code);
            $constantName = (string) $name;
            // Str::snake() splits every capital of ALL_CAPS names; preserve underscores instead.
            $key = $constantName === strtoupper($constantName) ? strtolower($constantName) : Str::snake($constantName);
            $definitions[$code] = $messagePrefix . $key;
        }

        if ($definitions === []) {
            throw new InvalidArgumentException("Error-code interface [{$constantsInterface}] declares no constants.");
        }

        $this->errors->registerMany($definitions, $module);
        $this->errorCodeInterfaces[$module] = $constantsInterface;
    }

    /** @return array<string, class-string> module => constants interface */
    public function errorCodeInterfaces(): array
    {
        return $this->errorCodeInterfaces;
    }

    public function bootModules(): void
    {
        if ($this->booted) {
            return;
        }
        foreach ($this->modules as $module) {
            $module->boot($this);
        }
        $this->booted = true;
    }

    protected function assertCodeInModuleSegment(string $module, int $code): void
    {
        $range = $this->errors->segment($module)
            ?? throw new InvalidArgumentException("Module \"{$module}\" has not claimed a code segment.");

        if ($code < $range['start'] || $code > $range['end']) {
            throw new InvalidArgumentException(
                "Code [{$code}] is outside module \"{$module}\" segment [{$range['start']}, {$range['end']}]."
            );
        }
    }

    /**
     * @param array<string, mixed> $range
     */
    protected function validateRange(array $range): void
    {
        if (!isset($range['start'], $range['end'])) {
            throw new InvalidArgumentException('codeRange() must return [start, end].');
        }
        if (!is_int($range['start']) || !is_int($range['end']) || $range['end'] < $range['start']) {
            throw new InvalidArgumentException('Invalid codeRange: start/end must be integers with end >= start.');
        }
        $moduleStart = (int) config('api.error_segments.module_start', 1000);
        if ($range['start'] < $moduleStart) {
            throw new InvalidArgumentException("Module segments must start at {$moduleStart} or above.");
        }
    }
}
