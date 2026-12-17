<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->nullable()->change();      // sayt orqali yuborgan odam Telegramga ulangunicha null
            $t->string('source', 8)->default('bot')->after('kind');        // bot | web
            $t->string('track_code', 12)->nullable()->unique()->after('source');
            $t->string('lang', 5)->nullable()->after('track_code');        // uz | oz | ru | en
        });

        Schema::create('ticket_files', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id')->index();
            $t->string('path');
            $t->string('name');
            $t->unsignedInteger('size')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_files');
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropColumn(['source', 'track_code', 'lang']);
        });
    }
};
