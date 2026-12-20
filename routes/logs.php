<?php

use Biin2013\LaravelApi\Http\Controllers\ApiLogsController;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | API log read routes
 |--------------------------------------------------------------------------
 |
 | Exposed at GET /api_logs and protected by auth:sanctum by default. The
 | path and middleware can be changed via config api.log_read.route and
 | api.log_read.middleware.
 |
 */

Route::get(config('api.log_read.route', 'api_logs'), ApiLogsController::class)
    ->middleware((array) config('api.log_read.middleware', ['auth:sanctum']));
