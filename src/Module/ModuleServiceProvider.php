<?php

namespace Biin2013\LaravelApi\Module;

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Illuminate\Support\ServiceProvider;

/**
 * Base class for module packages. A module package's auto-discovered provider
 * simply lists its modules here; the core kit registers them at boot.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** @var class-string<ModuleInterface>[] */
    protected array $modules = [];

    public function register(): void
    {
    }

    public function boot(): void
    {
        if (empty($this->modules)) {
            return;
        }

        // Defer until the core ModuleManager singleton is available.
        $this->app->booted(function ($app) {
            $manager = $app->make(ModuleManager::class);
            foreach ($this->modules as $module) {
                $manager->register($module);
            }
        });
    }
}
