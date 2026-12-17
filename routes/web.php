<?php

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Telegram webhook (ixtiyoriy). Standart rejim — `php artisan murojaat:polling` (webhook / nginx / HTTPS kerak emas).
Route::post('/telegram/webhook/{secret}', WebhookController::class)->withoutMiddleware(['web']);
