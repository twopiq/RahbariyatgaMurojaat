<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Leader extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public function name(string $l): string { return $this->{"name_$l"} ?: $this->name_uz; }
    public function post(string $l): string { return $this->{"post_$l"} ?: $this->post_uz; }
    public function short(string $l): string { return $this->{"short_$l"} ?: $this->post($l); }

    /** «Rektorga murojaat» bo'limi qabul qiluvchisi (umumiy rahbarlar ro'yxatida ko'rinmaydi) */
    public const ADVISOR = 'rektor_maslahatchi';

    /** Tartib bilan rahbarlar. $all=true bo'lsa maslahatchi ham kiradi (admin ro'yxati uchun). */
    public static function ordered(bool $all = false): Collection
    {
        return static::when(! $all, fn ($q) => $q->where('group', '!=', 'advisor'))->orderBy('sort')->get();
    }

    /** Rasm fayli: adminlar yuklagan (storage/app/photos) bo'lsa o'sha, aks holda resources/cards */
    public static function cardPath(string $card): ?string
    {
        $card = basename($card);
        foreach ([storage_path('app/photos/'.$card), resource_path('cards/'.$card)] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        return null;
    }

    /** Boshlang'ich rahbarlarni qo'shadi (mavjudlariga tegmaydi — adminlar kiritgan o'zgarishlar saqlanadi) */
    public static function syncDefaults(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/leaders.json')), true);
        if (config('murojaat.test_mode')) {
            $rows[] = ['id' => 'test', 'card' => 'test.jpg', 'group' => 'other', 'sort' => 999,
                'name' => ['uz' => 'Test Sinov', 'ru' => 'Тест Синов', 'en' => 'Test Sinov'],
                'post' => ['uz' => 'Sinov uchun (test)', 'ru' => 'Для проверки (тест)', 'en' => 'For testing'],
                'short' => ['uz' => '🧪 TEST (sinov)', 'ru' => '🧪 ТЕСТ', 'en' => '🧪 TEST']];
        }
        foreach ($rows as $r) {
            if (static::find($r['id'])) {
                continue;
            }
            $a = ['id' => $r['id'], 'card' => $r['card'], 'group' => $r['group'], 'sort' => $r['sort'], 'code' => Str::random(12)];
            foreach (['uz', 'ru', 'en'] as $l) {
                $a["name_$l"] = $r['name'][$l];
                $a["post_$l"] = $r['post'][$l];
                $a["short_$l"] = $r['short'][$l] ?? null;
            }
            static::create($a);
        }
        $admins = config('murojaat.admin_ids');
        if (config('murojaat.test_mode') && $admins) {
            static::where('id', 'test')->update(['tg_id' => min($admins)]);
        }
    }
}
