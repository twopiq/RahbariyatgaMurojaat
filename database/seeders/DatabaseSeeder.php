<?php

namespace Database\Seeders;

use App\Models\Leader;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Boshlang'ich rahbarlar ro'yxati (mavjudlariga tegmaydi). */
    public function run(): void
    {
        Leader::syncDefaults();
    }
}
