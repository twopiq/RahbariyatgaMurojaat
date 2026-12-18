<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'tg_id', 'active', 'two_factor'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'two_factor' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected $attributes = ['role' => 'moderator', 'active' => true];

    public function isAdmin(): bool { return $this->role === 'admin'; }

    /** Paroldan keyin Telegram kodi kerakmi: admin uchun majburiy, moderator xohlasa */
    public function needsTwoFactor(): bool { return $this->isAdmin() || $this->two_factor; }

    public function isModerator(): bool { return $this->role === 'moderator'; }

    /** Bu foydalanuvchi Telegram orqali qabul qiluvchi (maslahatchi) sifatida ulangan rahbar id lari */
    public function leaderIds(): array
    {
        return $this->tg_id ? Leader::where('tg_id', $this->tg_id)->pluck('id')->all() : [];
    }
}
