<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];

    /** Qaydni yozadi. $actor: User yoki 'tg:ID' / 'applicant' / 'system' */
    public static function log(string $action, User|string|null $actor = null, ?int $ticketId = null, array $meta = []): self
    {
        return static::create([
            'user_id' => $actor instanceof User ? $actor->id : null,
            'actor' => $actor instanceof User ? 'user:'.$actor->id : ($actor ?: 'system'),
            'action' => $action,
            'ticket_id' => $ticketId,
            'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
