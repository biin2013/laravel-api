<?php

use Biin2013\LaravelApi\Http\Controllers\SystemConfigController;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | System config routes
 |--------------------------------------------------------------------------
 |
 | Public endpoints exposing configuration flags the client needs before
 | login (e.g. which login methods are enabled). Loaded independently of the
 | auth routes so they remain available even when auth is disabled. The route
 | path and middleware come from config api.system_config.
 |
 */

if (config('api.system_config.enabled', true)) {
    Route::get(config('api.system_config.route', 'system/config'), SystemConfigController::class)
        ->middleware(config('api.system_config.middleware', []));
}
