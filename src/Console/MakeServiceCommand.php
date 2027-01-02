<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Scaffolds a business service with its input DTO, input validator and unit
 * tests.
 *
 * A service holds the business logic (extending Services\ApiService); the
 * validator extends Validation\ApiValidator and validates request input; the
 * DTO implements Contracts\InputContract so the controller pipeline validates
 * input and injects the DTO automatically; each piece gets a test skeleton.
 */
class MakeServiceCommand extends Command
{
    protected $signature = 'api:make-service
                            {name : Service name, e.g. Order\\PlaceOrder or PlaceOrder}
                            {--force : Overwrite existing files}';

    protected $description = 'Create a business service, its input DTO, validator and unit tests';

    public function handle(Filesystem $files): int
    {
        $raw = trim((string) $this->argument('name'), "\\/ \t\n\r\0\x0B");

        if ($raw === '') {
            $this->error('The service name must not be empty.');
            return self::FAILURE;
        }

        [$serviceClass, $namespaceSuffix, , $dtoClass] = $this->parseName($raw);
        $validatorClass = $serviceClass . 'Validator';

        $namespaceSuffix = $namespaceSuffix !== '' ? '\\' . $namespaceSuffix : '';

        $serviceFqcn = 'App\\Services' . $namespaceSuffix . '\\' . $serviceClass;
        $dtoFqcn = 'App\\Dtos' . $namespaceSuffix . '\\' . $dtoClass;
        $validatorFqcn = 'App\\Validators' . $namespaceSuffix . '\\' . $validatorClass;

        $subPath = $namespaceSuffix !== '' ? str_replace('\\', '/', $namespaceSuffix) . '/' : '';

        $servicePath = base_path('app/Services/' . $subPath . $serviceClass . '.php');
        $dtoPath = base_path('app/Dtos/' . $subPath . $dtoClass . '.php');
        $validatorPath = base_path('app/Validators/' . $subPath . $validatorClass . '.php');
        $serviceTestPath = base_path('tests/Unit/Services/' . $subPath . $serviceClass . 'Test.php');
        $validatorTestPath = base_path('tests/Unit/Validators/' . $subPath . $validatorClass . 'Test.php');

        $paths = [$servicePath, $dtoPath, $validatorPath, $serviceTestPath, $validatorTestPath];

        if (!$this->option('force') && $this->anyExists($files, $paths)) {
            $this->error('One or more target files already exist. Use --force to overwrite.');
            return self::FAILURE;
        }

        foreach ([$servicePath, $dtoPath, $validatorPath, $serviceTestPath, $validatorTestPath] as $path) {
            $files->ensureDirectoryExists(dirname($path));
        }

        $files->put($servicePath, $this->serviceStub($serviceFqcn, $serviceClass, $dtoFqcn, $dtoClass));
        $files->put($dtoPath, $this->dtoStub($dtoFqcn, $dtoClass, $validatorFqcn, $validatorClass));
        $files->put($validatorPath, $this->validatorStub($validatorFqcn, $validatorClass));
        $files->put($serviceTestPath, $this->serviceTestStub($serviceFqcn, $serviceClass));
        $files->put($validatorTestPath, $this->validatorTestStub($validatorFqcn, $validatorClass));

        $this->info("Service [{$serviceClass}] created.");
        $this->line("  Service:   {$servicePath}");
        $this->line("  DTO:       {$dtoPath}");
        $this->line("  Validator: {$validatorPath}");
        $this->line("  Test:      {$serviceTestPath}");
        $this->line("  Test:      {$validatorTestPath}");
        $this->line('Next: declare fields and rules in the validator, mirror them in the DTO fromValidated(), implement the service, and add a thin ApiController whose handle() takes the input DTO.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $paths
     */
    protected function anyExists(Filesystem $files, array $paths): bool
    {
        foreach ($paths as $path) {
            if ($files->exists($path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Split a name such as "Order\PlaceOrder" into its service class,
     * namespace suffix, domain prefix and DTO class.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    protected function parseName(string $name): array
    {
        $parts = array_values(array_filter(explode('\\', $name), fn ($p) => $p !== ''));

        $service = Str::studly((string) array_pop($parts));
        $namespaceSuffix = implode('\\', array_map(fn ($p) => Str::studly($p), $parts));

        $domain = $namespaceSuffix !== '' ? $parts[0] : $service;

        return [$service, $namespaceSuffix, Str::studly($domain), $service . 'Input'];
    }

    protected function serviceStub(string $fqcn, string $serviceClass, string $dtoFqcn, string $dtoClass): string
    {
        $namespace = $this->namespaceOf($fqcn);

        return <<<PHP
<?php

namespace {$namespace};

use {$dtoFqcn};
use Biin2013\\LaravelApi\\Services\\ApiService;

class {$serviceClass} extends ApiService
{
    public function __invoke({$dtoClass} \$input): mixed
    {
        // Implement the business logic here. Failures use \$this->fail() /
        // \$this->notFound(); atomic writes use \$this->transaction().
        return [];
    }
}
PHP;
    }

    protected function dtoStub(
        string $fqcn,
        string $dtoClass,
        string $validatorFqcn,
        string $validatorClass,
    ): string {
        $namespace = $this->namespaceOf($fqcn);

        return <<<PHP
<?php

namespace {$namespace};

use {$validatorFqcn};
use Biin2013\\LaravelApi\\Contracts\\InputContract;

final class {$dtoClass} implements InputContract
{
    public function __construct(
        // public readonly string \$name,
    ) {
    }

    public static function validator(): string
    {
        return {$validatorClass}::class;
    }

    public static function fromValidated(array \$validated): static
    {
        // Only read keys declared in the validator's rules().
        return new static(
            // name: (string) \$validated['name'],
        );
    }
}
PHP;
    }

    protected function validatorStub(string $fqcn, string $validatorClass): string
    {
        $namespace = $this->namespaceOf($fqcn);

        return <<<PHP
<?php

namespace {$namespace};

use Biin2013\\LaravelApi\\Validation\\ApiValidator;

final class {$validatorClass} extends ApiValidator
{
    protected function rules(array \$data): array
    {
        // \$data holds route parameters merged over query + body input; the
        // route value wins on key collision. Only keys declared in rules()
        // reach the input DTO. Customise messages via messages() / attributes().
        return [
            // 'name' => ['required', 'string'],
        ];
    }
}
PHP;
    }

    protected function serviceTestStub(string $serviceFqcn, string $serviceClass): string
    {
        $namespace = $this->testNamespace('Services', $serviceFqcn);

        return <<<PHP
<?php

namespace {$namespace};

use {$serviceFqcn};
use PHPUnit\\Framework\\TestCase;

class {$serviceClass}Test extends TestCase
{
    public function test_example(): void
    {
        \$this->assertTrue(true);
    }
}
PHP;
    }

    protected function validatorTestStub(string $validatorFqcn, string $validatorClass): string
    {
        $namespace = $this->testNamespace('Validators', $validatorFqcn);

        return <<<PHP
<?php

namespace {$namespace};

use {$validatorFqcn};
use PHPUnit\\Framework\\TestCase;

class {$validatorClass}Test extends TestCase
{
    public function test_example(): void
    {
        \$this->assertTrue(true);
    }
}
PHP;
    }

    protected function namespaceOf(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');

        return $pos === false ? '' : substr($fqcn, 0, $pos);
    }

    /**
     * Build the test namespace: Tests\Unit\{layer}\{suffix from the app FQCN}.
     */
    protected function testNamespace(string $layer, string $fqcn): string
    {
        $base = "Tests\\Unit\\{$layer}";
        $ns = $this->namespaceOf($fqcn);

        $prefix = $layer === 'Services' ? 'App\\Services' : 'App\\Validators';

        if ($ns === $prefix || !str_starts_with($ns, $prefix . '\\')) {
            return $base;
        }

        return $base . '\\' . substr($ns, strlen($prefix) + 1);
    }
}
