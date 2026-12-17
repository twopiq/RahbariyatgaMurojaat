<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyQuestion extends Model
{
    protected $guarded = [];
    protected $casts = ['text' => 'array', 'options' => 'array', 'other' => 'boolean'];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function textIn(string $lang): string
    {
        return Survey::pick($this->text, $lang);
    }

    public function optionIn(int $i, string $lang): string
    {
        return Survey::pick($this->options[$i] ?? [], $lang);
    }
}
