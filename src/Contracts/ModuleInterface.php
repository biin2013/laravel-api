<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Module\ModuleManager;

interface ModuleInterface
{
    /**
     * Unique module identifier, e.g. "order".
     */
    public function name(): string;

    /**
     * The inclusive error-code segment claimed by this module.
     *
     * @return array{start: int, end: int}
     */
    public function codeRange(): array;

    /**
     * Register error codes, routes and container bindings for this module.
     */
    public function register(ModuleManager $manager): void;

    /**
     * Called after all modules have been registered (optional boot logic).
     */
    public function boot(ModuleManager $manager): void;
}
