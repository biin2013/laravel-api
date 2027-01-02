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

        /*
         * Whether to resolve the language per-request from the client (via the
         * Accept-Language header or an explicit value, see `source` below).
         * When false, messages always follow the application's own locale
         * (app.locale / App::setLocale()) and the SetLocale middleware is not
         * registered. This switch is independent of `enabled`, which governs
         * whether translation keys are resolved at all.
         */
        'negotiate' => env('API_LOCALIZATION_NEGOTIATE', true),

        /*
         * Locales a client may request per-request. Only these values (and
         * their hyphen/underscore variants) are accepted; anything else is
         * ignored and the default app.locale is kept. Add a language here
         * together with its lang/vendor/api/{locale} translation files.
         */
        'supported_locales' => ['en', 'zh_CN'],

        /*
         * Where the request locale comes from:
         *   - `accept`  : the Accept-Language header (REST standard, default)
         *   - `param`   : an explicit query parameter, named by `param`
         *   - `header`  : an explicit header, named by `header`
         *   - `mixed`   : explicit value first, then Accept-Language
         */
        'source' => 'accept',
        'param' => 'lang',
        'header' => 'X-Locale',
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
    | api codes are standard HTTP statuses (400-599) and map to
    | themselves; everything else uses `default`.
    |
    | This package only owns api codes below 1000. Business codes (1000+)
    | are registered by modules/applications themselves; the api package does not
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
    | segments via codeRange(). Api codes are standard HTTP statuses
    | (400-599, see HttpStatus) and are not configured here.
    |
    */
    'error_segments' => [
        'success'     => 0,
        'module_start' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Api error codes
    |--------------------------------------------------------------------------
    |
    | Registered into the registry at boot. Api codes are standard HTTP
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
    | Maps api/laravel exception classes to business codes. The unified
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
            'sms_code' => false,
            'wechat_qr' => false,
        ],
        'credentials' => ['username', 'password'],

        /*
         * SMS verification-code login.
         *
         * `enabled` is the master switch for this login method: when false the
         * SmsLoginMethod is not registered (POST /auth/token/sms returns 400)
         * and the code-request endpoint is not loaded. Flip it at runtime to
         * turn the whole SMS login on/off without touching `auth.methods`.
         *
         * `phone_field` names the request field carrying the phone number;
         * `purpose` tags code records so login codes do not collide with other
         * flows. `length` / `numeric` control generated codes, `ttl` is the
         * code lifetime in minutes and `cooldown` the minimum seconds between
         * two sends to the same number.
         *
         * `driver` selects the code store: `database` (SmsCode model, table
         * `table`) or `cache` (Laravel cache store `cache_store` with key
         * prefix `cache_prefix`). Codes are always stored as a one-way hash
         * and addressed by a public `serial` returned on send.
         *
         * Sending is delegated to an SmsSenderInterface implementation bound
         * by the host application (e.g. overtrue/easy-sms); the package ships
         * no provider integration.
         */
        'sms' => [
            'enabled' => false,
            'phone_field' => 'phone',
            'purpose' => 'login',
            'length' => 6,
            'numeric' => true,
            'ttl' => 5,
            'cooldown' => 60,
            'driver' => 'database',
            'table' => 'sms_codes',
            'cache_store' => null,
            'cache_prefix' => 'sms_code',
        ],

        /*
         * WeChat QR login.
         *
         * `enabled` is the master switch for this login method: when false the
         * WechatQrLoginMethod is not registered (POST /auth/token/wechat_qr
         * returns 400) and the QR endpoints are not loaded. Flip it at runtime
         * to turn the whole QR login on/off without touching `auth.methods`.
         *
         * A two-phase flow: `POST /auth/wechat/qr` creates a ticket (scene id)
         * and returns the QR content; after the user scans and confirms,
         * `POST /auth/wechat/qr/status` reports the scan state and
         * `POST /auth/token/wechat_qr` exchanges the scene id for a token.
         *
         * `openid_field` names the credential field used to look up the local
         * user by WeChat openid; `ttl` is the ticket lifetime in seconds and
         * `driver` selects the ticket store (`database` table `table`, or
         * `cache` store `cache_store` with key prefix `cache_prefix`).
         *
         * The QR creation and scan resolution are delegated to a
         * WechatQrProviderInterface implementation bound by the host
         * application (e.g. overtrue/wechat); the package ships no SDK
         * integration.
         */
        'wechat_qr' => [
            'enabled' => false,
            'openid_field' => 'wechat_openid',
            'ttl' => 300,
            'driver' => 'database',
            'table' => 'wechat_qr_tickets',
            'cache_store' => null,
            'cache_prefix' => 'wechat_qr_ticket',
        ],

        /*
         * Multi-method login.
         *
         * `method_field` names the request field carrying the login method.
         * `default_method` is used when that field is absent (set via
         * API_LOGIN_METHOD to switch the default without code changes).
         * `methods` maps method names to LoginMethodInterface implementations;
         * business modules may add or replace methods at boot via
         * LoginMethodProviderInterface or ModuleManager::registerLoginMethod().
         * `allowed_methods` optionally restricts which methods may be used
         * (null = all registered methods).
         */
        'method_field' => 'method',
        'default_method' => env('API_LOGIN_METHOD', 'password'),
        'methods' => [
            'password' => \Biin2013\LaravelApi\Auth\LoginMethods\PasswordLoginMethod::class,
        ],
        'allowed_methods' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Default administrator
    |--------------------------------------------------------------------------
    |
    | Used by `php artisan api:user-admin` to create the system administrator
    | account or update its password. Administrator status is not stored in the
    | database: a user is an administrator when its unique `username` exactly
    | matches `admin.username` (see the UseAdmin trait). The user model is
    | resolved from `auth.providers.users.model`. Every successful run
    | generates a random 8-character password and prints it to the console.
    |
    | The command fails when the account already exists; pass `-p` to update
    | the password of an existing account. Run the command before opening
    | public registration so nobody else can claim the administrator username
    | first. After changing `username`, run the command again to create the new
    | account; the previous account loses administrator status immediately.
    |
    */
    'admin' => [
        'username' => env('API_ADMIN_USERNAME', 'admin'),
        'name' => env('API_ADMIN_NAME', 'Administrator'),
        'email' => env('API_ADMIN_EMAIL', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | System config endpoint
    |--------------------------------------------------------------------------
    |
    | A public endpoint exposing a small set of configuration flags the client
    | needs before login (e.g. whether SMS or WeChat QR login are enabled).
    | `enabled` registers GET {route}; `middleware` defaults to an empty list so
    | the endpoint is publicly reachable, set to ['auth:sanctum'] to protect it.
    |
    */
    'system_config' => [
        'enabled' => true,
        'route' => 'system/config',
        'middleware' => [],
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
    | Enum
    |--------------------------------------------------------------------------
    |
    | Configuration for AbstractEnum (the constant enum base class).
    |
    */
    'enum' => [
        /*
        | The language-file directory holding per-enum translations. Each enum
        | subclass extends AbstractEnum and maps a translation file named after
        | its class (StatusEnum -> status.php) inside lang/{locale}/{group}/.
        | The full translation key is built as {group}.{prefix}.{constant_name_lowercased},
        | e.g. `enums.status.pending`. Override via API_ENUM_TRANSLATION_GROUP.
        */
        'translation_group' => env('API_ENUM_TRANSLATION_GROUP', 'enums'),

        /*
        | The keys used by AbstractEnum::toSelectOptions() for each entry's value
        | and label. Defaults to `value` / `label`; a per-call argument overrides
        | these. Change them (or the env vars) to align with a front-end component
        | that expects different field names, e.g. `id` / `name`.
        */
        'select_options' => [
            'value_key' => env('API_ENUM_SELECT_VALUE_KEY', 'value'),
            'label_key' => env('API_ENUM_SELECT_LABEL_KEY', 'label'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model cache
    |--------------------------------------------------------------------------
    |
    | Caching for rarely-updated tables (config, units, dictionaries, ...).
    | Cache keys are built as `{namespace}_{class-token}_{key-name}`:
    |
    |   - `namespace` isolates this package's keys from the rest of the app
    |     (empty by default, so it can be omitted).
    |   - `class-token` is derived from the BaseCache subclass FQCN (lowercased,
    |     with `root_model` stripped and `\` replaced by `_`), so subclasses
    |     never collide.
    |
    | `enabled` is the master switch: when false every BaseCache operation
    | becomes a no-op and models resolve straight from the database. `store`
    | selects the cache store (null = the default store). `default_ttl` is the
    | TTL in seconds (null = forever); the cache still invalidates instantly
    | because models flush it on write via the UseInvalidatesCache trait.
    |
    */
    'cache' => [
        'enabled'     => true,
        'store'       => null,
        'namespace'   => '',
        'root_model'  => '',
        'default_ttl' => null,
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
    | `php artisan api:error-code-generate` alongside ApiErrorCode and
    | every interface registered via ModuleManager::registerCodeConstants().
    | Useful for application-level codes or modules that register codes manually.
    |
    */
    'error_code_constants' => [
        // App\Support\CustomErrorCode::class,
    ],

];
