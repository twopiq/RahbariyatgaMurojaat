<?php

namespace App\Jobs;

use App\Bot\BotHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Albom (bir nechta rasm) bitta murojaat bo'lishi uchun: rasmlar kelib bo'lgach bir marta ishlov beriladi. */
class ProcessAlbum implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $message) {}

    public function handle(BotHandler $bot): void
    {
        $key = ['chat_id' => $this->message['chat']['id'], 'media_group_id' => $this->message['media_group_id']];
        $ids = DB::table('album_items')->where($key)->orderBy('message_id')->pluck('message_id')->map(fn ($x) => (int) $x)->all();
        DB::table('album_items')->where($key)->delete();
        DB::table('album_groups')->where($key)->delete();
        $ids = $ids ?: [$this->message['message_id']];
        $bot->content($this->message, $ids);
    }
}
