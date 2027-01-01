<?php

namespace Biin2013\LaravelApi;

use Biin2013\LaravelApi\Auth\LoginMethods\PasswordLoginMethod;
use Biin2013\LaravelApi\Auth\LoginMethods\SmsLoginMethod;
use Biin2013\LaravelApi\Auth\LoginMethods\WechatQrLoginMethod;
use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Auth\Stores\CacheSmsCodeStore;
use Biin2013\LaravelApi\Auth\Stores\CacheWechatQrStore;
use Biin2013\LaravelApi\Auth\Stores\DatabaseSmsCodeStore;
use Biin2013\LaravelApi\Auth\Stores\DatabaseWechatQrStore;
use Biin2013\LaravelApi\Concretes\DatabaseApiLogger;
use Biin2013\LaravelApi\Concretes\DatabaseApiLogReader;
use Biin2013\LaravelApi\Concretes\DefaultApiController;
use Biin2013\LaravelApi\Concretes\FileApiLogger;
use Biin2013\LaravelApi\Concretes\FileApiLogReader;
use Biin2013\LaravelApi\Concretes\NullSmsSender;
use Biin2013\LaravelApi\Concretes\NullWechatQrProvider;
use Biin2013\LaravelApi\Concretes\QueuedApiLogger;
use Biin2013\LaravelApi\Concretes\SanctumTokenService;
use Biin2013\LaravelApi\Concretes\SyncApiLogger;
use Biin2013\LaravelApi\Console\ClearCacheCommand;
use Biin2013\LaravelApi\Console\CreateAdminCommand;
use Biin2013\LaravelApi\Console\ExportErrorCodesCommand;
use Biin2013\LaravelApi\Console\GenerateErrorCodesCommand;
use Biin2013\LaravelApi\Console\ImportDataCommand;
use Biin2013\LaravelApi\Console\MakeModuleCommand;
use Biin2013\LaravelApi\Console\MakeServiceCommand;
use Biin2013\LaravelApi\Contracts\ApiControllerContract;
use Biin2013\LaravelApi\Contracts\ApiLoggerInterface;
use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use Biin2013\LaravelApi\Contracts\ResponseInterface;
use Biin2013\LaravelApi\Contracts\SmsCodeStoreInterface;
use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;
use Biin2013\LaravelApi\Contracts\WechatQrStoreInterface;
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Error\Handler as ApiHandler;
use Biin2013\LaravelApi\Http\Middleware\ForceJsonRequest;
use Biin2013\LaravelApi\Http\Middleware\SetLocale;
use Biin2013\LaravelApi\Log\ApiLogMiddleware;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Response\ResponseFactory;
use Biin2013\LaravelApi\Support\MessageTranslator;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;

class ApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/api.php', 'api');

        // Core singletons
        $this->app->singleton(MessageTranslator::class, function ($app) {
            return new MessageTranslator($app->make('translator'));
        });

        $this->app->singleton(ErrorCodeRegistry::class, function ($app) {
            $registry = new ErrorCodeRegistry($app->make(MessageTranslator::class));
            $registry->registerMany($app['config']->get('api.errors', []), 'api');
            return $registry;
        });

        $this->app->singleton(ModuleManager::class, function ($app) {
            return new ModuleManager($app, $app->make(ErrorCodeRegistry::class));
        });

        $this->app->singleton(ResponseFactory::class, function ($app) {
            return new ResponseFactory(
                $app->make(ErrorCodeRegistry::class),
                $app->make(MessageTranslator::class)
            );
        });
        $this->app->alias(ResponseFactory::class, 'api.response');

        // The controller base-class behaviour is one replaceable contract.
        // Rebinding it swaps the whole receive/handle/respond pipeline for
        // every controller extending ApiController.
        $this->app->bind(ApiControllerContract::class, DefaultApiController::class);

        $this->app->bind(ApiHandler::class, function ($app) {
            return new ApiHandler($app->make(ResponseFactory::class));
        });

        // Contracts bound to default implementations, replaceable by host app.
        $this->app->bind(TokenServiceInterface::class, SanctumTokenService::class);
        $this->app->bind(SmsSenderInterface::class, NullSmsSender::class);
        $this->app->bind(SmsCodeStoreInterface::class, function ($app) {
            return match ($app['config']->get('api.auth.sms.driver', 'database')) {
                'cache' => new CacheSmsCodeStore($app->make('cache')->store(
                    $app['config']->get('api.auth.sms.cache_store')
                )),
                default => new DatabaseSmsCodeStore(),
            };
        });
        $this->app->bind(WechatQrProviderInterface::class, NullWechatQrProvider::class);
        $this->app->bind(WechatQrStoreInterface::class, function ($app) {
            return match ($app['config']->get('api.auth.wechat_qr.driver', 'database')) {
                'cache' => new CacheWechatQrStore($app->make('cache')->store(
                    $app['config']->get('api.auth.wechat_qr.cache_store')
                )),
                default => new DatabaseWechatQrStore(),
            };
        });
        $this->app->singleton(LoginMethodManager::class, function ($app) {
            return new LoginMethodManager($app);
        });
        // Storage writer: chosen by driver. Replaceable by host app.
        $this->app->bind(ApiLogWriterInterface::class, function ($app) {
            return match ($app['config']->get('api.log.driver', 'database')) {
                'file' => new FileApiLogger(
                    $app['config']->get('api.log.channel', 'daily'),
                    $app['config']->get('api.log.level', 'info'),
                ),
                default => new DatabaseApiLogger(
                    $app['config']->get('api.log.table', 'api_logs'),
                    $app['config']->get('api.log.connection')
                ),
            };
        });

        // Entry-point logger: queue-backed by default, optional inline writes.
        $this->app->bind(ApiLoggerInterface::class, function ($app) {
            if ($app['config']->get('api.log.async', true)) {
                return new QueuedApiLogger(
                    $app->make(\Illuminate\Contracts\Bus\Dispatcher::class),
                    $app['config']->get('api.log.queue.connection'),
                    $app['config']->get('api.log.queue.name')
                );
            }

            return new SyncApiLogger($app->make(ApiLogWriterInterface::class));
        });

        // Read-side query service, matched to the configured storage driver.
        // Replaceable by host app.
        $this->app->bind(ApiLogReaderInterface::class, function ($app) {
            if ($app['config']->get('api.log.driver', 'database') === 'file') {
                return new FileApiLogReader(
                    $app['config']->get('api.log.channel', 'daily')
                );
            }

            return new DatabaseApiLogReader(
                $app['config']->get('api.log.table', 'api_logs'),
                $app['config']->get('api.log.connection')
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/api.php' => config_path('api.php'),
            ], 'api-config');

            $this->publishes([
                __DIR__ . '/../database/migrations/' => database_path('migrations'),
            ], 'api-migrations');

            $this->publishes([
                __DIR__ . '/../lang/' => lang_path('vendor/api'),
            ], 'api-translations');

            $this->commands([
                MakeModuleCommand::class,
                MakeServiceCommand::class,
                ExportErrorCodesCommand::class,
                GenerateErrorCodesCommand::class,
                ImportDataCommand::class,
                ClearCacheCommand::class,
                CreateAdminCommand::class,
            ]);
        }

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'api');
        $this->registerMiddleware();
        $this->registerLoginMethods();
        $this->loadRoutes();
        $this->loadLogReadRoutes();
        $this->loadSystemConfigRoutes();
        $this->registerExceptionRendering();

        // Register modules declared in config after the container is ready.
        $this->app->booted(function ($app) {
            $manager = $app->make(ModuleManager::class);
            foreach ($app['config']->get('api.modules', []) as $module) {
                $manager->register($module);
            }
            $manager->bootModules();
        });
    }

    protected function registerMiddleware(): void
    {
        $router = $this->app->make(\Illuminate\Routing\Router::class);
        $router->aliasMiddleware('api.log', ApiLogMiddleware::class);

        // Force JSON negotiation at the top of the api group. This must run
        // before route middleware (auth:sanctum) so the Authenticate middleware
        // never resolves a "login" redirect while building the exception.
        if (config('api.auth.force_json', true)) {
            $this->prependToApiGroup(ForceJsonRequest::class);
        }

        // Resolve the per-request locale before any response is built, so all
        // envelope messages (including auth/404 failures) follow the client's
        // language. Runs after ForceJsonRequest but still ahead of route
        // middleware; order between the two is immaterial.
        if (config('api.localization.negotiate', true)) {
            $this->prependToApiGroup(SetLocale::class);
        }

        if (config('api.log.enabled', true)) {
            $router->pushMiddlewareToGroup('api', ApiLogMiddleware::class);
        }
    }

    /**
     * Prepend a middleware to the api group regardless of when the HTTP Kernel
     * is resolved. The Kernel owns the middleware groups and re-syncs them to
     * the Router every time they change, so we always mutate the Kernel (never
     * the Router directly):
     *
     * - In a real app the Kernel is resolved before providers boot, so we can
     *   prepend immediately.
     * - In Testbench (and other late-resolve boot flows) the Kernel is resolved
     *   after boot, so an afterResolving hook applies the change once it exists.
     *
     * Both paths are idempotent because prepend deduplicates.
     */
    protected function prependToApiGroup(string $middleware): void
    {
        $kernelContract = \Illuminate\Contracts\Http\Kernel::class;

        if ($this->app->resolved($kernelContract)) {
            $this->app->make($kernelContract)->prependMiddlewareToGroup('api', $middleware);
            return;
        }

        $this->app->afterResolving(
            \Illuminate\Contracts\Http\Kernel::class,
            function ($resolvedKernel) use ($middleware): void {
                $resolvedKernel->prependMiddlewareToGroup('api', $middleware);
            }
        );
    }

    /**
     * Hook the unified handler into Laravel's exception pipeline via a
     * renderable callback, so API requests always receive the standard envelope.
     */
    protected function registerExceptionRendering(): void
    {
        /** @var ExceptionHandler $handler */
        $handler = $this->app->make(ExceptionHandler::class);

        if (!method_exists($handler, 'renderable')) {
            return;
        }

        $handler->renderable(function (Throwable $e, $request) {
            if (!$this->wantsApi($request)) {
                return null;
            }

            return $this->app->make(ApiHandler::class)->render($request, $e);
        });
    }

    protected function wantsApi(\Illuminate\Http\Request $request): bool
    {
        if ($request->expectsJson()) {
            return true;
        }

        // Any route belonging to the api middleware group, or guarded by
        // Sanctum, is an API route regardless of the Accept header. This is
        // the most reliable signal because it follows the host app's own
        // routing intent rather than guessing from the URL.
        $route = $request->route();
        if ($route instanceof \Illuminate\Routing\Route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if ($middleware === 'api' || $middleware === 'auth:sanctum') {
                    return true;
                }
            }
        }

        $prefix = trim((string) config('api.auth.route_prefix', 'auth'), '/');
        $logRoute = trim((string) config('api.log_read.route', 'api_logs'), '/');

        $patterns = array_filter([
            $prefix !== '' ? $prefix . '/*' : null,
            'api/*',
            $logRoute !== '' ? $logRoute : null,
        ]);

        // Host applications may declare additional API path patterns that
        // should always receive the standard envelope instead of a redirect.
        foreach ((array) config('api.auth.api_paths', []) as $pattern) {
            $patterns[] = ltrim((string) $pattern, '/');
        }

        foreach ($patterns as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Load login methods from configuration: built-in defaults first, then
     * configured implementations (which may override the defaults). Modules
     * are registered later in the `booted` callback and can override again.
     *
     * The built-in SMS and WeChat QR methods are registered only when their
     * respective `enabled` switch is on, so each can be turned on/off at
     * runtime without editing `auth.methods`.
     */
    protected function registerLoginMethods(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $default = config('api.auth.default_method', 'password');
        $manager->setDefault(is_string($default) && trim($default) !== '' ? $default : 'password');

        if (!array_key_exists('password', $manager->all())) {
            $manager->register(PasswordLoginMethod::class);
        }

        // Optional built-in methods, gated by their `enabled` switch.
        if (config('api.auth.sms.enabled', false)) {
            $manager->register(SmsLoginMethod::class);
        }
        if (config('api.auth.wechat_qr.enabled', false)) {
            $manager->register(WechatQrLoginMethod::class);
        }

        foreach ((array) config('api.auth.methods', []) as $name => $method) {
            $manager->register($method, override: true, name: is_string($name) ? $name : null);
        }

        $allowed = config('api.auth.allowed_methods');
        if (is_array($allowed)) {
            /** @var list<string> $allowed */
            $manager->allow($allowed);
        }
    }

    protected function loadRoutes(): void
    {
        if (!config('api.auth.enabled', true)) {
            return;
        }

        Route::prefix(config('api.auth.route_prefix', 'auth'))
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');
    }

    protected function loadLogReadRoutes(): void
    {
        if (!config('api.log_read.enabled', true) || !config('api.log.enabled', true)) {
            return;
        }

        Route::middleware('api')->group(__DIR__ . '/../routes/logs.php');
    }

    protected function loadSystemConfigRoutes(): void
    {
        if (!config('api.system_config.enabled', true)) {
            return;
        }

        Route::middleware('api')->group(__DIR__ . '/../routes/system.php');
    }
}
