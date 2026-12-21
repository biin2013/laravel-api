<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Scaffolds a standalone module Composer package skeleton.
 */
class MakeModuleCommand extends Command
{
    protected $signature = 'api:module:make
                            {name : Module name in StudlyCase, e.g. Order}
                            {start : First error code of the module segment}
                            {count=1000 : Number of error codes in the module segment}
                            {--force : Overwrite existing files}';

    protected $description = 'Create a standalone module package skeleton for the API kit';

    public function handle(Filesystem $files): int
    {
        $name = Str::studly($this->argument('name'));
        $slug = strtolower($name);
        $vendor = 'biin2013';
        $package = 'laravel-api-module-' . $slug;
        $namespace = 'Biin2013\\' . $name;
        $dir = base_path('../' . $package);

        $start = $this->parseCode('start');
        if ($start === null) {
            return self::FAILURE;
        }

        $count = $this->parseCode('count');
        if ($count === null) {
            return self::FAILURE;
        }

        $moduleStart = (int) config('api.error_segments.module_start', 1000);
        if ($start < $moduleStart) {
            $this->error("The start code must be {$moduleStart} or above.");
            return self::FAILURE;
        }

        if ($count < 1) {
            $this->error("The count of error codes must be 1 or above.");
            return self::FAILURE;
        }

        $end = $start + $count - 1;

        if ($files->exists($dir) && !$this->option('force')) {
            $this->error("Directory [{$dir}] already exists. Use --force to overwrite.");
            return self::FAILURE;
        }

        $files->ensureDirectoryExists($dir . '/src/Providers');
        $files->ensureDirectoryExists($dir . '/routes');
        $files->ensureDirectoryExists($dir . '/config');
        $files->ensureDirectoryExists($dir . '/lang/en');
        $files->ensureDirectoryExists($dir . '/lang/zh_CN');

        $files->put($dir . '/composer.json', $this->composerStub($name, $package, $namespace));
        $files->put($dir . '/src/' . $name . 'Module.php', $this->moduleStub($name, $slug, $namespace, $start, $end));
        $files->put($dir . '/src/Providers/' . $name . 'ModuleServiceProvider.php', $this->providerStub($name, $slug, $namespace));
        $files->put($dir . '/routes/api.php', $this->routesStub());
        $files->put($dir . '/lang/en/errors.php', $this->langStub($name, 'en'));
        $files->put($dir . '/lang/zh_CN/errors.php', $this->langStub($name, 'zh_CN'));
        $files->put($dir . '/README.md', $this->readmeStub($name, $package, $slug));

        $this->info("Module package [{$package}] created at {$dir}");
        $this->line("Error-code segment: [{$start}, {$end}]");
        $this->line("Translation namespace: {$slug} (keys like {$slug}::errors.*)");
        $this->line('Next: add the package to your composer repositories and require it.');

        return self::SUCCESS;
    }

    /**
     * Read a non-negative integer argument; report an error when malformed.
     */
    protected function parseCode(string $argument): ?int
    {
        $value = $this->argument($argument);

        if (!is_string($value) || !preg_match('/^\d+$/', $value)) {
            $this->error("The {$argument} value [" . (is_scalar($value) ? $value : '') . '] must be a non-negative integer.');
            return null;
        }

        return (int) $value;
    }

    protected function composerStub(string $name, string $package, string $namespace): string
    {
        $ns = str_replace('\\', '\\\\', rtrim($namespace, '\\')) . '\\';
        return json_encode([
            'name' => "biin2013/{$package}",
            'description' => "{$name} module for biin2013/laravel-api",
            'type' => 'library',
            'license' => 'MIT',
            'require' => [
                'php' => '^8.3',
                'biin2013/laravel-api' => '^1.0',
            ],
            'autoload' => ['psr-4' => [$ns => 'src/']],
            'extra' => [
                'laravel' => [
                    'providers' => [$namespace . '\\Providers\\' . $name . 'ModuleServiceProvider'],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }

    protected function moduleStub(string $name, string $slug, string $namespace, int $start, int $end): string
    {
        return <<<PHP
<?php

namespace {$namespace};

use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Module\ModuleManager;
use Illuminate\Support\Facades\Route;

class {$name}Module implements ModuleInterface
{
    public function name(): string
    {
        return '{$name}';
    }

    public function codeRange(): array
    {
        return ['start' => {$start}, 'end' => {$end}];
    }

    public function register(ModuleManager \$manager): void
    {
        \$manager->registerCode(\$this->name(), {$start}, '{$slug}::errors.operation_failed');

        Route::prefix('{$name}')->group(__DIR__ . '/../routes/api.php');
    }

    public function boot(ModuleManager \$manager): void
    {
        // Optional boot logic.
    }
}
PHP;
    }

    protected function providerStub(string $name, string $slug, string $namespace): string
    {
        return <<<PHP
<?php

namespace {$namespace}\Providers;

use Biin2013\LaravelApi\Module\ModuleServiceProvider as BaseModuleServiceProvider;
use {$namespace}\\{$name}Module;

class {$name}ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected array \$modules = [
        {$name}Module::class,
    ];

    public function boot(): void
    {
        // Own translation namespace: {$slug}::errors.* follows the app locale.
        \$this->loadTranslationsFrom(__DIR__ . '/../../lang', '{$slug}');

        if (\$this->app->runningInConsole()) {
            \$this->publishes([
                __DIR__ . '/../../lang' => lang_path('vendor/{$slug}'),
            ], '{$slug}-translations');
        }

        parent::boot();
    }
}
PHP;
    }

    protected function langStub(string $name, string $locale): string
    {
        $message = $locale === 'zh_CN' ? "{$name} 操作失败" : "{$name} operation failed";

        return <<<PHP
<?php

return [
    'operation_failed' => '{$message}',
];
PHP;
    }

    protected function routesStub(): string
    {
        return <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

// Define this module's API routes here.
// Route::get('/', fn () => response()->json([]));
PHP;
    }

    protected function readmeStub(string $name, string $package, string $slug): string
    {
        return "# {$package}\n\n{$name} module for `biin2013/laravel-api`.\n\nInstall via Composer; the service provider is auto-discovered.\n\n## Translations\n\nModule error messages use the `{$slug}::errors.*` namespace and follow the application locale automatically. Override them with:\n\n```bash\nphp artisan vendor:publish --tag={$slug}-translations\n```\n\nThen edit `lang/vendor/{$slug}/{locale}/errors.php`.\n";
    }
}
