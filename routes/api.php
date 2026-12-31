<?php

use App\Http\Controllers\Api\LmsVerificationController;
use App\Http\Middleware\ApiAuthenticationMiddleware;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\IdempotencyMiddleware;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/lms')->middleware([
    CorrelationIdMiddleware::class,
    ApiAuthenticationMiddleware::class,
    'throttle:api-lms',
])->group(function () {
    Route::post('/verification-requests', [LmsVerificationController::class, 'store'])
        ->middleware(IdempotencyMiddleware::class);
    Route::get('/verification-requests/{requestId}', [LmsVerificationController::class, 'show']);
    Route::post('/webhooks', fn () => response()->json(['success' => true, 'data' => ['accepted' => true]]));
});
