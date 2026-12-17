<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends Model
{
    protected $guarded = [];
    protected $casts = ['title' => 'array', 'anonymous' => 'boolean', 'active' => 'boolean'];

    public const AUDIENCES = ['staff', 'student', 'parent'];

    public function questions(): HasMany
    {
        return $this->hasMany(SurveyQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class);
    }

    /** Til bo'yicha matn; tarjima bo'sh bo'lsa o'zbekchasi (yangi lotin) ko'rsatiladi */
    public static function pick(?array $v, string $lang): string
    {
        $v ??= [];
        return trim((string) ($v[$lang] ?? '')) !== '' ? (string) $v[$lang] : (string) ($v['uz'] ?? '');
    }

    public function titleIn(string $lang): string
    {
        return self::pick($this->title, $lang);
    }
}
