<?php

namespace App\Support;

/** Bot matnlari (uz / ru / en): resources/i18n/bot.json */
class I18n
{
    private static ?array $d = null;

    private static function d(): array
    {
        return self::$d ??= json_decode(file_get_contents(resource_path('i18n/bot.json')), true);
    }

    public static function langs(): array { return self::d()['langs']; }

    public static function t(string $lang, string $key, array $vars = []): mixed
    {
        $all = self::d()['t'];
        $v = ($all[$lang] ?? $all['uz'])[$key] ?? $key;
        if (is_string($v) && $vars) {
            $map = [];
            foreach ($vars as $k => $x) {
                $map['{'.$k.'}'] = (string) $x;
            }
            $v = strtr($v, $map);
        }
        return $v;
    }

    /** Barcha tillardagi bir xil kalit matnlari (menyu tugmasini taniy olish uchun) */
    public static function variants(string $key): array
    {
        return array_values(array_unique(array_map(fn ($l) => $l[$key] ?? '', self::d()['t'])));
    }

    public static function status(string $lang): array { return self::t($lang, 'status'); }
}
