<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Scaffolds a business service with a companion input DTO and a unit test.
 *
 * A service holds the business logic (extending Services\ApiService); the DTO
 * carries request input via a fromRequest() factory that ApiController
 * auto-resolves; the test provides a starting skeleton. Controllers are left
 * as thin forwarders per docs/分层规范.md.
 */
class MakeServiceCommand extends Command
{
    protected $signature = 'api:service:make
                            {name : Service name, e.g. Order\\PlaceOrder or PlaceOrder}
                            {--force : Overwrite existing files}';

    protected $description = 'Create a business service, its input DTO and a unit test';

    public function handle(Filesystem $files): int
    {
        $raw = trim((string) $this->argument('name'), "\\/ \t\n\r\0\x0B");

        if ($raw === '') {
            $this->error('The service name must not be empty.');
            return self::FAILURE;
        }

        [$serviceClass, $namespaceSuffix, $domain, $dtoClass] = $this->parseName($raw);

        $serviceFqcn = 'App\\Services' . ($namespaceSuffix !== '' ? '\\' . $namespaceSuffix : '') . '\\' . $serviceClass;
        $dtoFqcn = 'App\\Dtos' . ($namespaceSuffix !== '' ? '\\' . $namespaceSuffix : '') . '\\' . $dtoClass;

        $servicePath = base_path('app/Services/' . str_replace('\\', '/', $namespaceSuffix) . '/' . $serviceClass . '.php');
        $servicePath = rtrim(str_replace('//', '/', $servicePath), '/');

        $dtoPath = base_path('app/Dtos/' . str_replace('\\', '/', $namespaceSuffix) . '/' . $dtoClass . '.php');
        $dtoPath = rtrim(str_replace('//', '/', $dtoPath), '/');

        $testPath = base_path('tests/Unit/Services/' . str_replace('\\', '/', $namespaceSuffix) . '/' . $serviceClass . 'Test.php');
        $testPath = rtrim(str_replace('//', '/', $testPath), '/');

        if (!$this->option('force') && ($files->exists($servicePath) || $files->exists($dtoPath) || $files->exists($testPath))) {
            $this->error('One or more target files already exist. Use --force to overwrite.');
            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($servicePath));
        $files->ensureDirectoryExists(dirname($dtoPath));
        $files->ensureDirectoryExists(dirname($testPath));

        $files->put($servicePath, $this->serviceStub($serviceFqcn, $serviceClass, $dtoFqcn, $dtoClass));
        $files->put($dtoPath, $this->dtoStub($dtoFqcn, $dtoClass));
        $files->put($testPath, $this->testStub($serviceFqcn, $serviceClass));

        $this->info("Service [{$serviceClass}] created.");
        $this->line("  Service: {$servicePath}");
        $this->line("  DTO:     {$dtoPath}");
        $this->line("  Test:    {$testPath}");
        $this->line('Next: implement the business logic in the service, declare input fields in the DTO, and add a thin ApiController forwarder.');

        return self::SUCCESS;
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
        $shortDto = $dtoClass;

        return <<<PHP
<?php

namespace {$this->namespaceOf($fqcn)};

use {$dtoFqcn};
use Biin2013\\LaravelApi\\Services\\ApiService;

class {$serviceClass} extends ApiService
{
    public function __invoke({$shortDto} \$input): mixed
    {
        // Implement the business logic here. Failures use \$this->fail() /
        // \$this->notFound(); atomic writes use \$this->transaction().
        return [];
    }
}
PHP;
    }

    protected function dtoStub(string $fqcn, string $dtoClass): string
    {
        return <<<PHP
<?php

namespace {$this->namespaceOf($fqcn)};

use Illuminate\\Http\\Request;

class {$dtoClass}
{
    public static function fromRequest(Request \$request): static
    {
        return new static();
    }
}
PHP;
    }

    protected function testStub(string $serviceFqcn, string $serviceClass): string
    {
        $namespace = $this->namespaceOf($serviceFqcn);

        return <<<PHP
<?php

namespace Tests\\Unit\\Services\\{$this->unitNamespaceSuffix($serviceFqcn)};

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

    protected function namespaceOf(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');

        return $pos === false ? '' : substr($fqcn, 0, $pos);
    }

    protected function unitNamespaceSuffix(string $fqcn): string
    {
        // Derive the namespace between App\Services\ and the class name.
        $prefix = 'App\\Services';
        $ns = $this->namespaceOf($fqcn);

        if ($ns === $prefix || !str_starts_with($ns, $prefix . '\\')) {
            return '';
        }

        return substr($ns, strlen($prefix) + 1);
    }
}
