<?php

use App\Http\Controllers\RektorSite;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Telegram webhook (ixtiyoriy). Standart rejim — `php artisan murojaat:polling` (webhook / nginx / HTTPS kerak emas).
Route::post('/telegram/webhook/{secret}', WebhookController::class)->withoutMiddleware(['web']);

// «Rektorga murojaat» veb-sayti (domen ildizida). Murojaatlar botdagi Rektor maslahatchisiga tushadi.
Route::get('/', [RektorSite::class, 'index'])->name('site.index');
Route::post('/', [RektorSite::class, 'submit'])->name('site.submit');
Route::get('/done/{code}', [RektorSite::class, 'done'])->name('site.done');
Route::match(['get', 'post'], '/status', [RektorSite::class, 'status'])->name('site.status');
