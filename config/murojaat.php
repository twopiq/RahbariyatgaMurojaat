<?php

// Rahbariyatga murojaat (Telegram bot + Mini App) sozlamalari. Qiymatlar .env dan olinadi.
$ids = [];
foreach (explode(',', (string) env('ADMIN_IDS', '')) as $x) {
    $x = trim($x);
    if ($x !== '' && ctype_digit(ltrim($x, '-'))) {
        $ids[] = (int) $x;
    }
}

return [
    'bot_token' => env('BOT_TOKEN', ''),
    'bot_username' => ltrim((string) env('BOT_USERNAME', ''), '@'),
    'admin_ids' => $ids,
    // Sinov rejimi: ro'yxatga "Test" rahbari qo'shiladi va birinchi adminga ulanadi (serverda o'chiring)
    'test_mode' => filter_var(env('TEST_MODE', false), FILTER_VALIDATE_BOOLEAN),

    // Sayt qaysi yo'l ostida ishlaydi (surovnoma.ttysi.uz/tg/murojaat)
    'prefix' => trim((string) env('MUROJAAT_PREFIX', 'tg/murojaat'), '/'),
    // Mini App ning to'liq HTTPS manzili. Bo'sh bo'lsa APP_URL + prefix olinadi.
    'webapp_url' => rtrim((string) env('MUROJAAT_WEBAPP_URL', ''), '/'),
    // Webhook yo'li uchun maxfiy so'z (bo'sh bo'lsa BOT_TOKEN dan hosil qilinadi)
    'webhook_secret' => env('WEBHOOK_SECRET', ''),

    'max_text' => 3500,
    'max_per_hour' => 5,
    'tz_offset' => 5,          // O'zbekiston vaqti UTC+5 (arxiv sanalari uchun)
    'sse_seconds' => 25,       // real-time oqim bir ulanishda necha soniya ochiq turadi
    'album_wait' => 3,         // albomning oxirgi rasmidan keyin necha soniya kutish
    'max_photo' => 8 * 1024 * 1024,
];
