<?php

use Biin2013\LaravelApi\Http\Controllers\CreateWechatQrController;
use Biin2013\LaravelApi\Http\Controllers\IssueTokenController;
use Biin2013\LaravelApi\Http\Controllers\RefreshTokenController;
use Biin2013\LaravelApi\Http\Controllers\RevokeTokenController;
use Biin2013\LaravelApi\Http\Controllers\SendSmsCodeController;
use Biin2013\LaravelApi\Http\Controllers\WechatQrStatusController;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | Authentication routes (prefix comes from config api.auth.route_prefix)
 |--------------------------------------------------------------------------
 */

if (config('api.auth.routes.issue', true)) {
    Route::post('token', IssueTokenController::class);
}

if (config('api.auth.routes.sms_code', false) && config('api.auth.sms.enabled', false)) {
    Route::post('sms/code', SendSmsCodeController::class);
}

if (config('api.auth.routes.wechat_qr', false) && config('api.auth.wechat_qr.enabled', false)) {
    Route::post('wechat/qr', CreateWechatQrController::class);
    Route::post('wechat/qr/status', WechatQrStatusController::class);
}

Route::middleware('auth:sanctum')->group(function () {
    if (config('api.auth.routes.refresh', true)) {
        Route::post('token/refresh', RefreshTokenController::class);
    }
    if (config('api.auth.routes.revoke', true)) {
        Route::delete('token', RevokeTokenController::class);
    }
});

// Registered last so /auth/token/refresh keeps precedence over {method}.
if (config('api.auth.routes.issue', true)) {
    Route::post('token/{method}', IssueTokenController::class)
        ->where('method', '(?!refresh$)[A-Za-z0-9_-]+');
}
