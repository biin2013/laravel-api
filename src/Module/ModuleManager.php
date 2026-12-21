<?php

namespace Biin2013\LaravelApi\Module;

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Coordinates module registration, code-segment claiming and boot.
 */
class ModuleManager
{
    /** @var array<string, ModuleInterface> */
    protected array $modules = [];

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

        // If boot has already run (late module package), boot this one now.
        if ($this->booted) {
            $module->boot($this);
        }

        return $module;
    }

    public function has(string $name): bool
    {
        return isset($this->modules[$name]);
    }

    public function get(string $name): ModuleInterface
    {
        return $this->modules[$name] ?? throw new InvalidArgumentException("Module \"{$name}\" is not registered.");
    }

    /** @return array<string, ModuleInterface> */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * Register an error code on behalf of a module, scoped to its segment.
     */
    public function registerCode(string $module, int $code, string|array $message): void
    {
        $range = $this->errors->segment($module)
            ?? throw new InvalidArgumentException("Module \"{$module}\" has not claimed a code segment.");

        if ($code < $range['start'] || $code > $range['end']) {
            throw new InvalidArgumentException(
                "Code [{$code}] is outside module \"{$module}\" segment [{$range['start']}, {$range['end']}]."
            );
        }

        $this->errors->register($code, $message, $module);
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
