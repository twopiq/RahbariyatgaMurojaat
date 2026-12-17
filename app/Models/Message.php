<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $guarded = [];
    protected $casts = ['delivered' => 'boolean'];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    /** Albom bo'lsa — barcha xabar id lari */
    public function idList(): array
    {
        return $this->ids ? array_map('intval', explode(',', $this->ids)) : [];
    }
}
