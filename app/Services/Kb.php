<?php

namespace App\Services;

/** Inline / oddiy klaviatura yordamchilari */
final class Kb
{
    public static function btn(string $text, string $data): array { return ['text' => $text, 'callback_data' => $data]; }
    public static function inline(array $rows): array { return ['inline_keyboard' => $rows]; }
    public static function grid(array $buttons, int $per): array { return array_chunk($buttons, $per); }
}
