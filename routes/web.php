<?php

use App\Http\Controllers\PanelController;
use App\Http\Controllers\TwoFactor;
use App\Http\Controllers\PanelSurveyController;
use App\Http\Controllers\PanelAdvisorController;
use App\Http\Controllers\PanelUserController;
use App\Http\Controllers\RektorSite;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Telegram webhook (ixtiyoriy). Standart rejim — `php artisan murojaat:polling` (webhook / nginx / HTTPS kerak emas).
Route::post('/telegram/webhook/{secret}', WebhookController::class)->withoutMiddleware(['web']);

// «Rektorga murojaat» veb-sayti (domen ildizida). Murojaatlar botdagi Rektor maslahatchisiga tushadi.
Route::get('/', [RektorSite::class, 'index'])->name('site.index');
Route::post('/', [RektorSite::class, 'submit'])->name('site.submit');
Route::post('/survey/{survey}', [RektorSite::class, 'survey'])->name('site.survey');
Route::get('/survey-done', [RektorSite::class, 'surveyDone'])->name('site.survey.done');
Route::get('/done/{code}', [RektorSite::class, 'done'])->name('site.done');
Route::match(['get', 'post'], '/status', [RektorSite::class, 'status'])->name('site.status');
Route::get('/status/file/{file}', [RektorSite::class, 'file'])->middleware('signed')->name('site.file');
Route::get('/status/{code}', [RektorSite::class, 'statusShow'])->name('site.status.show');
Route::post('/status/{code}/comment', [RektorSite::class, 'comment'])->name('site.comment');
Route::post('/status/{code}/relink', [RektorSite::class, 'relink'])->name('site.relink');

// Veb-panel (admin / moderator). Hudud cheklovidan tashqarida, faqat login bilan.
Route::prefix('panel')->group(function () {
    Route::get('login', [PanelController::class, 'loginForm'])->name('panel.login');
    Route::post('login', [PanelController::class, 'login'])->name('panel.login.post');
    Route::get('2fa', [TwoFactor::class, 'form'])->name('panel.2fa');
    Route::post('2fa', [TwoFactor::class, 'verify'])->name('panel.2fa.verify')->middleware('throttle:20,1');
    Route::post('2fa/resend', [TwoFactor::class, 'resend'])->name('panel.2fa.resend')->middleware('throttle:6,1');
    Route::post('2fa/cancel', [TwoFactor::class, 'cancel'])->name('panel.2fa.cancel');
    Route::middleware(['auth', 'role:admin,moderator'])->group(function () {
        Route::post('logout', [PanelController::class, 'logout'])->name('panel.logout');
        Route::get('security', [TwoFactor::class, 'security'])->name('panel.security');
        Route::post('security/2fa', [TwoFactor::class, 'toggle'])->name('panel.security.2fa');
        Route::get('/', [PanelController::class, 'index'])->name('panel.index');
        Route::get('tickets/{ticket}', [PanelController::class, 'show'])->name('panel.show');
        Route::post('tickets/{ticket}/reveal', [PanelController::class, 'reveal'])->name('panel.reveal');
        Route::post('tickets/{ticket}/accept', [PanelController::class, 'accept'])->name('panel.accept');
        Route::post('tickets/{ticket}/reply', [PanelController::class, 'reply'])->name('panel.reply');
        Route::post('tickets/{ticket}/note', [PanelController::class, 'note'])->name('panel.note');
        Route::post('tickets/{ticket}/close', [PanelController::class, 'close'])->name('panel.close');
        Route::post('tickets/{ticket}/reopen', [PanelController::class, 'reopen'])->name('panel.reopen');
        Route::get('files/{file}', [PanelController::class, 'file'])->name('panel.file');

        // Foydalanuvchilar: faqat admin
        Route::middleware('role:admin')->prefix('users')->group(function () {
            Route::get('/', [PanelUserController::class, 'index'])->name('panel.users');
            Route::get('create', [PanelUserController::class, 'create'])->name('panel.users.create');
            Route::post('/', [PanelUserController::class, 'store'])->name('panel.users.store');
            Route::get('{user}', [PanelUserController::class, 'edit'])->name('panel.users.edit');
            Route::post('{user}', [PanelUserController::class, 'update'])->name('panel.users.update');
            Route::post('{user}/toggle', [PanelUserController::class, 'toggle'])->name('panel.users.toggle');
            Route::post('{user}/password', [PanelUserController::class, 'resetPassword'])->name('panel.users.password');
            Route::post('{user}/2fa-off', [PanelUserController::class, 'twoFactorOff'])->name('panel.users.2fa');
            Route::post('{user}/delete', [PanelUserController::class, 'destroy'])->name('panel.users.delete');
        });

        // Maslahatchining Telegram ulanishi: faqat admin
        Route::middleware('role:admin')->prefix('advisor')->group(function () {
            Route::get('/', [PanelAdvisorController::class, 'index'])->name('panel.advisor');
            Route::post('reset', [PanelAdvisorController::class, 'reset'])->name('panel.advisor.reset');
        });

        // So'rovnoma konstruktori va natijalar: faqat admin
        Route::middleware('role:admin')->prefix('surveys')->group(function () {
            Route::get('/', [PanelSurveyController::class, 'index'])->name('panel.surveys');
            Route::post('/', [PanelSurveyController::class, 'store'])->name('panel.surveys.store');
            Route::get('{survey}', [PanelSurveyController::class, 'show'])->name('panel.surveys.show');
            Route::post('{survey}', [PanelSurveyController::class, 'update'])->name('panel.surveys.update');
            Route::post('{survey}/delete', [PanelSurveyController::class, 'destroy'])->name('panel.surveys.delete');
            Route::post('{survey}/questions', [PanelSurveyController::class, 'addQuestion'])->name('panel.surveys.q.add');
            Route::post('{survey}/questions/{question}', [PanelSurveyController::class, 'updateQuestion'])->name('panel.surveys.q.update');
            Route::post('{survey}/questions/{question}/delete', [PanelSurveyController::class, 'deleteQuestion'])->name('panel.surveys.q.delete');
            Route::post('{survey}/reveal', [PanelSurveyController::class, 'reveal'])->name('panel.surveys.reveal');
            Route::get('{survey}/export', [PanelSurveyController::class, 'export'])->name('panel.surveys.export');
        });
    });
});
