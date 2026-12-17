<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;

class MurojaatUser extends Command
{
    protected $signature = 'murojaat:user {email} {role=moderator : admin | moderator} {--name= : F.I.Sh.} {--tg= : Telegram ID (maslahatchi sifatida bog\'lanadi)} {--password= : bo\'sh bo\'lsa so\'raladi}';
    protected $description = "Panel foydalanuvchisini yaratadi yoki yangilaydi (admin / moderator). Parol shu yerda belgilanadi.";

    public function handle(): int
    {
        $role = $this->argument('role');
        if (! in_array($role, ['admin', 'moderator'], true)) {
            $this->error('Rol: admin yoki moderator.');
            return self::FAILURE;
        }
        $email = strtolower(trim($this->argument('email')));
        $user = User::firstOrNew(['email' => $email]);
        $pass = $this->option('password') ?: $this->secret('Parol (kamida 10 belgi)');
        if (strlen((string) $pass) < 10) {
            $this->error('Parol kamida 10 belgidan iborat bo\'lsin.');
            return self::FAILURE;
        }
        $user->fill(['name' => $this->option('name') ?: ($user->name ?: $email), 'role' => $role, 'active' => true, 'password' => $pass]);
        if ($this->option('tg')) {
            $user->tg_id = (int) $this->option('tg');
        }
        $user->save();
        AuditLog::log('user.saved', 'system', null, ['user' => $user->id, 'role' => $role]);
        $this->info("Tayyor: {$user->email} ({$role}).");
        return self::SUCCESS;
    }
}
