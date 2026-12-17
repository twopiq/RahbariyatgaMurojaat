<?php

namespace App\Console\Commands;

use App\Bot\BotHandler;
use App\Models\Leader;
use App\Services\Telegram;
use Illuminate\Console\Command;

class MurojaatPolling extends Command
{
    protected $signature = 'murojaat:polling';
    protected $description = "Mahalliy sinov uchun: webhooksiz (getUpdates) rejimda botni ishga tushiradi. Serverda webhook ishlating.";

    public function handle(Telegram $tg, BotHandler $bot): int
    {
        if (! config('murojaat.bot_token')) {
            $this->error('BOT_TOKEN .env da yo\'q.');
            return self::FAILURE;
        }
        Leader::syncDefaults();
        $tg->call('deleteWebhook');
        $this->info('Bot ishlayapti (to\'xtatish: Ctrl+C). Mini App uchun alohida: php artisan serve');
        $offset = 0;
        $useQueue = config('queue.default') !== 'sync';
        while (true) {
            try {
                $updates = $tg->call('getUpdates', ['offset' => $offset, 'timeout' => 2, 'allowed_updates' => ['message', 'callback_query']]);
            } catch (\Throwable $e) {
                $this->warn('getUpdates: '.$e->getMessage());
                sleep(3);
                continue;
            }
            foreach ($updates as $u) {
                $offset = $u['update_id'] + 1;
                try {
                    $bot->handle($u);
                } catch (\Throwable $e) {
                    $this->error($e->getMessage());
                    report($e);
                }
            }
            if ($useQueue) {      // albom ishlovi (kechiktirilgan job lar)
                $this->callSilently('queue:work', ['--stop-when-empty' => true]);
            }
        }
    }
}
