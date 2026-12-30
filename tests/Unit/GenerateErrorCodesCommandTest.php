<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ApiErrorCode;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;

class GenerateErrorCodesCommandTest extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/laravel-api-generate-' . uniqid();
        mkdir($this->tmp . '/app', 0777, true);
        $this->app->setBasePath($this->tmp . '/app');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tmp);

        parent::tearDown();
    }

    public function test_generates_aggregate_class_with_api_and_module_interfaces(): void
    {
        $this->app->make(ModuleManager::class)->register(
            new class implements \Biin2013\LaravelApi\Contracts\ModuleInterface {
                public function name(): string
                {
                    return 'order';
                }

                public function namespace(): string
                {
                    return 'App\Order';
                }

                public function codeRange(): array
                {
                    return ['start' => 10000, 'end' => 10999];
                }

                public function register(ModuleManager $manager): void
                {
                    $manager->registerCodeConstants('order', FakeGeneratorOrderErrorCode::class, 'order::errors.');
                }

                public function boot(ModuleManager $manager): void
                {
                }
            }
        );

        $this->artisan('api:error-codes:generate', ['--class' => 'App\\Support\\GeneratedOne'])
            ->expectsOutputToContain('Generated [App\Support\GeneratedOne]')
            ->assertSuccessful();

        $path = $this->tmp . '/app/app/Support/ErrorCode.php';
        $this->assertFileExists($path);

        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString('namespace App\Support;', $contents);
        $this->assertStringContainsString('final class GeneratedOne implements', $contents);
        $this->assertStringContainsString('\\' . ApiErrorCode::class, $contents);
        $this->assertStringContainsString('\\' . FakeGeneratorOrderErrorCode::class, $contents);

        require_once $path;
        $this->assertSame(10001, constant('App\\Support\\GeneratedOne::ORDER_NOT_FOUND'));
        $this->assertSame(403, constant('App\\Support\\GeneratedOne::FORBIDDEN'));
    }

    public function test_is_idempotent_and_requires_force_to_overwrite(): void
    {
        $path = $this->tmp . '/app/app/Support/ErrorCode.php';

        $this->artisan('api:error-codes:generate')
            ->expectsOutputToContain('Generated [App\Support\ErrorCode]')
            ->assertSuccessful();

        $original = (string) file_get_contents($path);

        $this->artisan('api:error-codes:generate')
            ->expectsOutputToContain('already up to date')
            ->assertSuccessful();
        $this->assertSame($original, file_get_contents($path));

        (new Filesystem())->put($path, "<?php\n// manual edit\n");

        $this->artisan('api:error-codes:generate')
            ->expectsOutputToContain('Use --force to overwrite')
            ->assertFailed();

        $this->artisan('api:error-codes:generate', ['--force' => true])
            ->expectsOutputToContain('Generated [App\Support\ErrorCode]')
            ->assertSuccessful();
        $this->assertSame($original, file_get_contents($path));
    }

    public function test_custom_class_and_path_options_are_used(): void
    {
        $this->artisan('api:error-codes:generate', [
            '--class' => 'App\\Enums\\MyCodes',
            '--path' => 'src/Enums/MyCodes.php',
        ])->assertSuccessful();

        $path = $this->tmp . '/app/src/Enums/MyCodes.php';
        $this->assertFileExists($path);
        $this->assertStringContainsString('namespace App\Enums;', (string) file_get_contents($path));
        $this->assertStringContainsString('final class MyCodes implements', (string) file_get_contents($path));
    }

    public function test_includes_extra_interfaces_from_config(): void
    {
        $this->app['config']->set('api.error_code_constants', [FakeExtraErrorCode::class]);

        $this->artisan('api:error-codes:generate', ['--class' => 'App\\Support\\GeneratedWithConfig'])
            ->assertSuccessful();

        $this->assertStringContainsString(
            '\\' . FakeExtraErrorCode::class,
            (string) file_get_contents($this->tmp . '/app/app/Support/ErrorCode.php')
        );
    }

    public function test_rejects_conflicting_constant_names(): void
    {
        $this->app['config']->set('api.error_code_constants', [FakeCollisionErrorCode::class]);

        $this->artisan('api:error-codes:generate')
            ->expectsOutputToContain('Constant [BAD_REQUEST] conflicts across interfaces')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->tmp . '/app/app/Support/ErrorCode.php');
    }

    public function test_rejects_invalid_options(): void
    {
        $this->app['config']->set('api.error_code_constants', ['Non\\Existent\\Interface']);

        $this->artisan('api:error-codes:generate')
            ->expectsOutputToContain('does not exist')
            ->assertFailed();

        $this->app['config']->set('api.error_code_constants', []);

        $this->artisan('api:error-codes:generate', ['--class' => 'invalid class'])
            ->expectsOutputToContain('Invalid class name')
            ->assertFailed();
    }
}

interface FakeGeneratorOrderErrorCode
{
    public const ORDER_NOT_FOUND = 10001;
}

interface FakeExtraErrorCode
{
    public const EXTRA_INVALID = 30001;
}

interface FakeCollisionErrorCode
{
    public const BAD_REQUEST = 400;
}
