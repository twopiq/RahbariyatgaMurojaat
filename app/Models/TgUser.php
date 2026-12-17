<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TgUser extends Model
{
    protected $table = 'tg_users';
    protected $primaryKey = 'tg_id';
    public $incrementing = false;
    protected $guarded = [];
    protected $casts = ['banned' => 'boolean'];

    public static function of(int $id): self
    {
        return self::firstOrCreate(['tg_id' => $id])->fresh();
    }

    public function complete(): bool
    {
        return $this->full_name && $this->status && $this->phone;
    }
}
