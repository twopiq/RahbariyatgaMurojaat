<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\TelegramAuth;
use Illuminate\Support\Facades\Route;

// Rahbariyatga murojaat: sayt https://<domen>/<prefix>/ (standart: tg/murojaat) ostida ishlaydi.
Route::prefix(config('murojaat.prefix'))->withoutMiddleware(['web'])->group(function () {
    Route::get('/', [SiteController::class, 'index']);
    Route::get('/health', fn () => response('ok'));
    Route::get('/cards/{name}', [SiteController::class, 'card'])->where('name', '[A-Za-z0-9._-]+');

    Route::post('/bot/{secret}', WebhookController::class);

    Route::prefix('api')->middleware(TelegramAuth::class)->group(function () {
        Route::get('/bootstrap', [ApiController::class, 'bootstrap']);
        Route::post('/profile', [ApiController::class, 'profile']);
        Route::get('/tickets', [ApiController::class, 'tickets']);
        Route::post('/tickets', [ApiController::class, 'create']);
        Route::get('/tickets/{id}', [ApiController::class, 'show'])->whereNumber('id');
        Route::post('/tickets/{id}/messages', [ApiController::class, 'send'])->whereNumber('id');
        Route::post('/tickets/{id}/close', [ApiController::class, 'close'])->whereNumber('id');
        Route::get('/tickets/{id}/stream', [ApiController::class, 'stream'])->whereNumber('id');
        Route::get('/archive', [ApiController::class, 'archive']);
        Route::get('/admin/leaders/{id}', [ApiController::class, 'leaderGet']);
        Route::put('/admin/leaders/{id}', [ApiController::class, 'leaderPut']);
        Route::post('/admin/leaders/{id}/photo', [ApiController::class, 'leaderPhoto']);
    });
});
