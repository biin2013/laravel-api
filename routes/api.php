<?php

use Biin2013\LaravelApi\Http\Controllers\IssueTokenController;
use Biin2013\LaravelApi\Http\Controllers\RefreshTokenController;
use Biin2013\LaravelApi\Http\Controllers\RevokeTokenController;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | Authentication routes (prefix comes from config api.auth.route_prefix)
 |--------------------------------------------------------------------------
 */

if (config('api.auth.routes.issue', true)) {
    Route::post('token', IssueTokenController::class);
}

Route::middleware('auth:sanctum')->group(function () {
    if (config('api.auth.routes.refresh', true)) {
        Route::post('token/refresh', RefreshTokenController::class);
    }
    if (config('api.auth.routes.revoke', true)) {
        Route::delete('token', RevokeTokenController::class);
    }
});
