<?php

namespace App\Support;

/** Rektorga murojaat veb-sayti matnlari (uz / oz / ru / en): resources/i18n/site.json */
class Site
{
    public const LANGS = ['uz', 'oz', 'ru', 'en'];

    private static ?array $d = null;

    private static function d(): array
    {
        return self::$d ??= json_decode(file_get_contents(resource_path('i18n/site.json')), true);
    }

    public static function names(): array
    {
        return array_map(fn ($l) => self::d()[$l]['name'], array_combine(self::LANGS, self::LANGS));
    }

    public static function t(string $lang, string $key, array $vars = []): string
    {
        $v = (self::d()[$lang] ?? self::d()['uz'])[$key] ?? $key;
        foreach ($vars as $k => $x) {
            $v = str_replace('{'.$k.'}', (string) $x, $v);
        }
        return $v;
    }

    /** Bot tili (uz/ru/en) — kirill o'zbekchasi bot uchun lotin o'zbekchasiga tengdir */
    public static function botLang(?string $lang): string
    {
        return match ($lang) { 'ru' => 'ru', 'en' => 'en', default => 'uz' };
    }
}
