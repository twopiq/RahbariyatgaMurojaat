<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 16)->default('moderator');                  // admin | moderator
            $t->unsignedBigInteger('tg_id')->nullable()->unique();         // Telegram ID: maslahatchi (leaders.tg_id) bilan bog'lanadi
            $t->boolean('active')->default(true);
        });

        Schema::create('applicants', function (Blueprint $t) {            // murojaatchilar (telefon bo'yicha yagona)
            $t->id();
            $t->string('phone', 32)->unique();
            $t->string('name');
            $t->unsignedBigInteger('tg_id')->nullable()->unique();
            $t->timestamp('phone_verified_at')->nullable();
            $t->boolean('blocked')->default(false);
            $t->timestamps();
        });

        Schema::table('tickets', function (Blueprint $t) {
            $t->string('state', 12)->default('new')->index();              // new | accepted | in_progress | answered | closed
            $t->unsignedBigInteger('assigned_to')->nullable()->index();    // users.id
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('applicant_id')->nullable()->index();
            $t->string('source_qr', 40)->nullable();
            $t->softDeletes();
        });
        DB::table('tickets')->where('closed', true)->update(['state' => 'closed', 'closed_at' => now()]);

        Schema::create('ticket_notes', function (Blueprint $t) {          // ichki izohlar (murojaatchiga ko'rinmaydi)
            $t->id();
            $t->unsignedBigInteger('ticket_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->text('body');
            $t->timestamps();
        });

        Schema::table('ticket_files', function (Blueprint $t) {
            $t->unsignedBigInteger('message_id')->nullable()->index();      // moderator javobiga biriktirilgan fayl
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('actor', 40)->nullable();                            // user:ID | tg:ID | applicant | system
            $t->string('action', 40)->index();
            $t->unsignedBigInteger('ticket_id')->nullable()->index();
            $t->text('meta')->nullable();                                   // JSON
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('ticket_files', fn (Blueprint $t) => $t->dropColumn('message_id'));
        Schema::dropIfExists('ticket_notes');
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropSoftDeletes();
            $t->dropColumn(['state', 'assigned_to', 'accepted_at', 'answered_at', 'closed_at', 'applicant_id', 'source_qr']);
        });
        Schema::dropIfExists('applicants');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'tg_id', 'active']));
    }
};
