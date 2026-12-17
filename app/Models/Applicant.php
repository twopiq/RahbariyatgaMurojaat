<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Applicant extends Model
{
    protected $guarded = [];
    protected $casts = ['blocked' => 'boolean', 'phone_verified_at' => 'datetime'];

    /** Telefon bo'yicha topadi yoki yaratadi; ism yangilanadi, tg_id (bo'lsa) bog'lanadi */
    public static function touchFor(string $phone, string $name, ?int $tgId = null): self
    {
        $a = static::firstOrNew(['phone' => $phone]);
        $a->name = $name;
        if ($tgId && ! static::where('tg_id', $tgId)->where('id', '!=', $a->id ?? 0)->exists()) {
            $a->tg_id = $tgId;
        }
        $a->save();
        return $a;
    }
}
