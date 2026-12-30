<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Module\ModuleManager;

interface ModuleInterface
{
    /**
     * Unique module identifier, e.g. "order". Also used as the translation
     * namespace for this module's language files and enums.
     */
    public function name(): string;

    /**
     * The module's root PHP namespace, e.g. "Acme\Order".
     *
     * Used to map enum subclasses (or any class) back to their owning module by
     * FQCN, so AbstractEnum can resolve the module's translation namespace
     * without per-enum configuration.
     */
    public function namespace(): string;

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
