<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $guarded = [];
    protected $casts = ['closed' => 'boolean'];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TicketFile::class);
    }

    public function isWeb(): bool
    {
        return $this->source === 'web';
    }

    public function leader()
    {
        return $this->belongsTo(Leader::class, 'leader_id');
    }
}
