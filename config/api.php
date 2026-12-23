<?php

use Biin2013\LaravelApi\Support\HttpStatus;

return [

    /*
    |--------------------------------------------------------------------------
    | Response Format
    |--------------------------------------------------------------------------
    |
    | The default response renderer. Built-in: json, xml. Any container-bound
    | implementation of ResponseInterface may also be used by name or class.
    |
    */
    'format' => env('API_RESPONSE_FORMAT', 'json'),

    /*
    |--------------------------------------------------------------------------
    | Envelope
    |--------------------------------------------------------------------------
    |
    | The three fields returned by every API response. `success_code` is the
    | value that means success (0 by default); anything else is a failure.
    |
    */
    'envelope' => [
        'code_field'    => 'code',
        'message_field' => 'message',
        'data_field'    => 'data',
        'success_code'  => 0,
        'success_message' => 'api::messages.success',
        'empty_data'    => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Message localization
    |--------------------------------------------------------------------------
    |
    | Registry messages and the success message are resolved through Laravel's
    | translator using the current application locale (app.locale, or a locale
    | set at runtime with App::setLocale()). Translation keys such as
    | `api::errors.403` and locale => message arrays are both supported. Plain
    | strings are returned verbatim. Set this to false to disable lookups and
    | return message definitions exactly as configured.
    |
    */
    'localization' => [
        'enabled' => env('API_LOCALIZATION_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP status policy
    |--------------------------------------------------------------------------
    |
    | `fixed` forces every response (success or failure) to use this single
    | HTTP status. The API distinguishes success and errors purely through the
    | business `code` in the envelope, so HTTP stays at 200. Set `fixed` to
    | null to let the HTTP status follow the code: success (0) uses `success`;
    | framework codes are standard HTTP statuses (400-599) and map to
    | themselves; everything else uses `default`.
    |
    | This package only owns framework codes below 1000. Business codes (1000+)
    | are registered by modules/applications themselves; the framework does not
    | reserve or map their ranges.
    |
    */
    'http_status' => [
        'fixed' => 200,
        'success' => HttpStatus::OK,
        'default' => HttpStatus::BAD_REQUEST,
    ],

    /*
    |--------------------------------------------------------------------------
    | Error-code segments
    |--------------------------------------------------------------------------
    |
    | `success` is the reserved success code (0). `module_start` is the lowest
    | code a business module may claim; modules declare their own non-overlapping
    | segments via codeRange(). Framework codes are standard HTTP statuses
    | (400-599, see HttpStatus) and are not configured here.
    |
    */
    'error_segments' => [
        'success'     => 0,
        'module_start' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Framework error codes
    |--------------------------------------------------------------------------
    |
    | Registered into the registry at boot. Framework codes are standard HTTP
    | status codes (see HttpStatus constants); messages are translation keys
    | resolved by the current locale. They can be overridden by a host app or
    | module via ErrorCodeRegistry::override() without changing the numeric
    | code. Publish the bundled strings with --tag=api-translations to edit
    | them in lang/vendor/api/{locale}/{errors,messages}.php.
    |
    */
    'errors' => [
        HttpStatus::BAD_REQUEST          => 'api::errors.400',
        HttpStatus::UNAUTHORIZED         => 'api::errors.401',
        HttpStatus::FORBIDDEN            => 'api::errors.403',
        HttpStatus::NOT_FOUND            => 'api::errors.404',
        HttpStatus::METHOD_NOT_ALLOWED   => 'api::errors.405',
        HttpStatus::CONFLICT             => 'api::errors.409',
        HttpStatus::UNPROCESSABLE_ENTITY => 'api::errors.422',
        HttpStatus::TOO_MANY_REQUESTS    => 'api::errors.429',
        HttpStatus::INTERNAL_SERVER_ERROR => 'api::errors.500',
    ],

    /*
    |--------------------------------------------------------------------------
    | Exception mapping
    |--------------------------------------------------------------------------
    |
    | Maps framework/laravel exception classes to business codes. The unified
    | handler uses these to convert any throwable into the standard envelope.
    |
    */
    'exception_map' => [
        Illuminate\Validation\ValidationException::class => HttpStatus::UNPROCESSABLE_ENTITY,
        Illuminate\Auth\AuthenticationException::class    => HttpStatus::UNAUTHORIZED,
        Illuminate\Auth\Access\AuthorizationException::class => HttpStatus::FORBIDDEN,
        Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class => HttpStatus::NOT_FOUND,
        Illuminate\Database\Eloquent\ModelNotFoundException::class => HttpStatus::NOT_FOUND,
        Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException::class => HttpStatus::TOO_MANY_REQUESTS,
        Illuminate\Http\Exceptions\ThrottleRequestsException::class => HttpStatus::TOO_MANY_REQUESTS,
        Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class => HttpStatus::METHOD_NOT_ALLOWED,
        Throwable::class => HttpStatus::INTERNAL_SERVER_ERROR,
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication (Sanctum)
    |--------------------------------------------------------------------------
    */
    'auth' => [
        'enabled' => true,
        'route_prefix' => 'auth',
        'token_name' => 'api-token',
        'token_ttl' => 120,
        'abilities' => ['*'],

        /*
         * Mark requests in the `api` middleware group as JSON requests before
         * authentication runs. This prevents Laravel from resolving the host
         * app's "login" redirect while building the AuthenticationException —
         * which otherwise throws RouteNotFoundException (500) on API apps that
         * have no login route. Keep enabled unless you deliberately want the
         * web-style redirect behaviour on your api routes.
         */
        'force_json' => true,

        /*
         * Additional path patterns (relative to the root, no leading slash)
         * that must always receive the standard error envelope rather than a
         * redirect to the host application's "login" route. Routes in the
         * `api` middleware group, routes using `auth:sanctum`, routes under
         * `route_prefix` / `api/*`, and JSON-expecting requests are already
         * detected automatically; use this for anything else.
         */
        'api_paths' => [],

        'routes' => [
            'issue'   => true,
            'refresh' => true,
            'revoke'  => true,
        ],
        'credentials' => ['email', 'password'],
    ],

    /*
    |--------------------------------------------------------------------------
    | API logging
    |--------------------------------------------------------------------------
    |
    | Built-in drivers: `database` writes to `table` / `connection`; `file`
    | writes through Laravel's logging system. For the file driver, `channel`
    | selects a Laravel log channel and `level` is the PSR-3 severity.
    |
    | `async` dispatches writes to a queued job instead of writing inline, so
    | requests are not blocked by log I/O. `queue` selects the connection and
    | queue name for that job (null = Laravel defaults).
    |
    */
    'log' => [
        'enabled' => true,
        'driver' => 'database',
        'table' => 'api_logs',
        'connection' => null,
        'channel' => 'daily',
        'level' => 'info',
        'async' => true,
        'queue' => [
            'connection' => null,
            'name' => null,
        ],
        'sample_rate' => 1.0,
        'exclude_paths' => ['health', 'up'],
        'sensitive_fields' => ['password', 'password_confirmation', 'token', 'access_token', 'secret', 'api_key', 'authorization'],
        'max_body_length' => 4096,
        'include_request' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | API log reading
    |--------------------------------------------------------------------------
    |
    | Built-in read endpoint / query service for displaying logs in a UI.
    | `enabled` registers GET {route} (e.g. /api_logs) supporting api/date
    | filters. Protected by auth:sanctum by default. Reads follow `log.driver`:
    | `database` queries the log table, while `file` parses the configured
    | Laravel log channel's files.
    |
    */
    'log_read' => [
        'enabled' => true,
        'route' => 'api_logs',
        'middleware' => ['auth:sanctum'],
        'per_page' => 20,
        'max_per_page' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Modules
    |--------------------------------------------------------------------------
    |
    | List of module classes (implementing ModuleInterface) to load. Modules
    | shipped as separate Composer packages register themselves via their own
    | auto-discovered ServiceProvider calling ModuleManager::register().
    |
    */
    'modules' => [
        // App\Modules\Order\OrderModule::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Additional error-code constant interfaces
    |--------------------------------------------------------------------------
    |
    | Interfaces listed here are merged into the aggregate class generated by
    | `php artisan api:error-codes:generate` alongside FrameworkErrorCode and
    | every interface registered via ModuleManager::registerCodeConstants().
    | Useful for application-level codes or modules that register codes manually.
    |
    */
    'error_code_constants' => [
        // App\Support\CustomErrorCode::class,
    ],

];
