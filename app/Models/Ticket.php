<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use SoftDeletes;

    public const STATES = ['new', 'accepted', 'in_progress', 'answered', 'closed'];

    protected $guarded = [];
    protected $casts = ['closed' => 'boolean', 'accepted_at' => 'datetime', 'answered_at' => 'datetime', 'closed_at' => 'datetime'];

    /** Eski `closed` ustuni va yangi `state` doim bir xil bo'lib turadi (bot kodi buzilmasligi uchun) */
    protected static function booted(): void
    {
        static::saving(function (Ticket $t) {
            if ($t->isDirty('state')) {
                $t->closed = $t->state === 'closed';
                $t->closed_at = $t->closed ? ($t->closed_at ?? now()) : null;
            } elseif ($t->isDirty('closed')) {
                $t->state = $t->closed ? 'closed' : ($t->state === 'closed' ? ($t->answered_at ? 'answered' : 'new') : $t->state);
                $t->closed_at = $t->closed ? ($t->closed_at ?? now()) : null;
            }
        });
    }

    public function applicant()
    {
        return $this->belongsTo(Applicant::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class);
    }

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
