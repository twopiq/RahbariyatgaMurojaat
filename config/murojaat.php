<?php

// Rahbariyatga murojaat (Telegram bot) sozlamalari. Qiymatlar .env dan olinadi.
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

    // Webhook rejimi uchun maxfiy so'z (bo'sh bo'lsa BOT_TOKEN dan hosil qilinadi). Polling rejimida kerak emas.
    'webhook_secret' => env('WEBHOOK_SECRET', ''),

    // «Rektorga murojaat» ni rektor saytiga ham uzatish (ixtiyoriy; bo'sh bo'lsa faqat Telegram)
    'site_url' => env('RECTOR_SITE_URL', ''),
    'site_token' => env('RECTOR_SITE_TOKEN', ''),

    // Botda eski «ekran» xabarlarini o'chirish (menyu, tanlovlar). 0 bo'lsa hech narsa o'chirilmaydi.
    // Telegramga faqat IPv4 orqali ulanish (IPv6 yo'li yopiq serverlar uchun). O'chirish: TG_IPV4=0
    'tg_ipv4' => filter_var(env('TG_IPV4', true), FILTER_VALIDATE_BOOLEAN),
    'clean_chat' => filter_var(env('CLEAN_CHAT', true), FILTER_VALIDATE_BOOLEAN),

    'max_text' => 3500,
    'max_per_hour' => 5,
    'tz_offset' => 5,          // O'zbekiston vaqti UTC+5 (arxiv sanalari uchun)
    'album_wait' => 3,         // albomning oxirgi rasmidan keyin necha soniya kutish
    'max_photo' => 8 * 1024 * 1024,
];
