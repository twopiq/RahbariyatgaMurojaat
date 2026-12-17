<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tg_users', function (Blueprint $t) {
            $t->unsignedBigInteger('tg_id')->primary();
            $t->string('lang', 5)->nullable();
            $t->string('full_name')->nullable();
            $t->string('status', 20)->nullable();
            $t->string('phone', 32)->nullable();
            $t->boolean('banned')->default(false);
            $t->timestamps();
        });

        Schema::create('leaders', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('card', 120);
            $t->string('group', 20);
            $t->unsignedSmallInteger('sort')->default(0);
            foreach (['uz', 'ru', 'en'] as $l) {
                $t->string("name_$l", 255);
                $t->string("post_$l", 500);
                $t->string("short_$l", 255)->nullable();
            }
            $t->unsignedBigInteger('tg_id')->nullable()->index();   // rahbarning Telegram ID si (bog'langan bo'lsa)
            $t->string('code', 40)->unique();                       // ulanish havolasi uchun kod
            $t->timestamps();
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('leader_id', 40)->index();
            $t->string('name');
            $t->string('status', 20);
            $t->string('phone', 32);
            $t->string('username')->nullable();
            $t->boolean('closed')->default(false);
            $t->timestamps();
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id')->index();
            $t->string('sender', 10);                               // user | leader
            $t->bigInteger('src_chat')->nullable();
            $t->bigInteger('src_msg')->nullable();
            $t->string('ids')->nullable();                          // albom: vergul bilan xabar id lari
            $t->text('text')->nullable();
            $t->boolean('delivered')->default(false);
            $t->timestamps();
        });

        Schema::create('msg_map', function (Blueprint $t) {
            $t->bigInteger('chat_id');
            $t->bigInteger('message_id');
            $t->unsignedBigInteger('ticket_id');
            $t->primary(['chat_id', 'message_id']);
        });

        Schema::create('bot_states', function (Blueprint $t) {      // FSM: foydalanuvchi qaysi bosqichda
            $t->unsignedBigInteger('tg_id')->primary();
            $t->string('state', 40)->nullable();
            $t->text('data')->nullable();
        });

        Schema::create('eph_messages', function (Blueprint $t) {    // chatni toza saqlash uchun vaqtinchalik xabarlar
            $t->id();
            $t->bigInteger('chat_id')->index();
            $t->bigInteger('message_id');
        });

        Schema::create('album_groups', function (Blueprint $t) {
            $t->bigInteger('chat_id');
            $t->string('media_group_id', 64);
            $t->primary(['chat_id', 'media_group_id']);
        });

        Schema::create('album_items', function (Blueprint $t) {
            $t->bigInteger('chat_id');
            $t->string('media_group_id', 64);
            $t->bigInteger('message_id');
            $t->primary(['chat_id', 'media_group_id', 'message_id']);
        });
    }

    public function down(): void
    {
        foreach (['album_items', 'album_groups', 'eph_messages', 'bot_states', 'msg_map', 'messages', 'tickets', 'leaders', 'tg_users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
