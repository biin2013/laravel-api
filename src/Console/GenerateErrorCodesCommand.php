<?php

namespace Biin2013\LaravelApi\Console;

use Biin2013\LaravelApi\Error\FrameworkErrorCode;
use Biin2013\LaravelApi\Module\ModuleManager;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use ReflectionClass;

/**
 * Generates the host application's aggregate ErrorCode class.
 *
 * The generated class implements FrameworkErrorCode plus every error-code
 * constants interface registered by modules (and any extra interfaces listed
 * in config('api.error_code_constants')), giving real class constants with
 * full IDE autocompletion without duplicating any constant definitions.
 */
class GenerateErrorCodesCommand extends Command
{
    protected $signature = 'api:error-codes:generate
                            {--path=app/Support/ErrorCode.php : Output path relative to base_path, or absolute}
                            {--class=App\\Support\\ErrorCode : Fully qualified class name of the generated aggregate}
                            {--force : Overwrite an existing file with different contents}';

    protected $description = 'Generate the aggregate ErrorCode class from framework and module constant interfaces';

    public function handle(ModuleManager $manager, Filesystem $files): int
    {
        $class = ltrim((string) $this->option('class'), '\\');
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $class)) {
            $this->error("Invalid class name [{$class}].");
            return self::FAILURE;
        }

        try {
            $interfaces = $this->collectInterfaces($manager);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $conflicts = $this->detectConstantConflicts($interfaces);
        if ($conflicts !== []) {
            foreach ($conflicts as $name => $owners) {
                $this->error(sprintf('Constant [%s] conflicts across interfaces: %s', $name, implode(', ', $owners)));
            }
            return self::FAILURE;
        }

        $offset = strrpos($class, '\\');
        $namespace = $offset === false ? '' : substr($class, 0, $offset);
        $shortName = $offset === false ? $class : substr($class, $offset + 1);
        $path = $this->resolvePath((string) $this->option('path'));
        $contents = $this->render($namespace, $shortName, $interfaces);

        if ($files->exists($path)) {
            if ($files->get($path) === $contents) {
                $this->info('Error code class is already up to date.');
                return self::SUCCESS;
            }
            if (! $this->option('force')) {
                $this->error("File [{$path}] already exists. Use --force to overwrite.");
                return self::FAILURE;
            }
        }

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $contents);

        $this->info(sprintf('Generated [%s] at %s (%d constant interfaces).', $class, $path, count($interfaces)));

        return self::SUCCESS;
    }

    /**
     * @return array<class-string, string> interface FQCN => owner label
     */
    protected function collectInterfaces(ModuleManager $manager): array
    {
        $interfaces = [FrameworkErrorCode::class => 'framework'];

        foreach ($manager->errorCodeInterfaces() as $module => $interface) {
            $interfaces[$interface] = (string) $module;
        }

        foreach ((array) config('api.error_code_constants', []) as $interface) {
            if (!is_string($interface) || !interface_exists($interface)) {
                throw new InvalidArgumentException(
                    sprintf('Configured error-code constants interface [%s] does not exist.', is_scalar($interface) ? (string) $interface : gettype($interface))
                );
            }
            $interfaces[$interface] ??= 'config';
        }

        return $interfaces;
    }

    /**
     * Detect constant names declared by more than one interface (PHP would
     * fail with an ambiguous-constant fatal error when implementing them).
     *
     * @param array<class-string, string> $interfaces
     * @return array<string, list<class-string>>
     */
    protected function detectConstantConflicts(array $interfaces): array
    {
        $seen = [];
        $conflicts = [];

        foreach (array_keys($interfaces) as $interface) {
            foreach ((new ReflectionClass($interface))->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() !== $interface) {
                    continue;
                }
                $name = $constant->getName();
                $seen[$name][] = $interface;
                if (count($seen[$name]) > 1) {
                    $conflicts[$name] = $seen[$name];
                }
            }
        }

        return $conflicts;
    }

    protected function resolvePath(string $path): string
    {
        if ($path === '') {
            $path = 'app/Support/ErrorCode.php';
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            return $path;
        }

        return base_path($path);
    }

    /**
     * @param array<class-string, string> $interfaces
     */
    protected function render(string $namespace, string $shortName, array $interfaces): string
    {
        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
        ];

        if ($namespace !== '') {
            $lines[] = 'namespace ' . $namespace . ';';
            $lines[] = '';
        }

        $lines[] = '/**';
        $lines[] = ' * Generated by `php artisan api:error-codes:generate`. Do not edit manually.';
        $lines[] = ' *';
        $lines[] = ' * Combines framework and module error-code constants so IDE autocompletion';
        $lines[] = ' * and static analysis see every code as a real class constant.';
        $lines[] = ' */';
        $lines[] = 'final class ' . $shortName . ' implements';
        $lines[] = implode(",\n", array_map(
            static fn (string $interface): string => '    \\' . ltrim($interface, '\\'),
            array_keys($interfaces)
        ));
        $lines[] = '{';
        $lines[] = '}';
        $lines[] = '';

        return implode("\n", $lines);
    }
}
