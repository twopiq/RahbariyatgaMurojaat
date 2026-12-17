<?php

namespace App\Console\Commands;

use App\Bot\BotHandler;
use App\Models\Leader;
use App\Services\Telegram;
use Illuminate\Console\Command;

class MurojaatPolling extends Command
{
    protected $signature = 'murojaat:polling';
    protected $description = "Botni ishga tushiradi (getUpdates). Webhook, nginx va HTTPS kerak emas — faqat internetga chiqish.";

    private bool $stop = false;

    public function handle(Telegram $tg, BotHandler $bot): int
    {
        if (! config('murojaat.bot_token')) {
            $this->error('BOT_TOKEN .env da yo\'q.');
            return self::FAILURE;
        }
        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {   // Ctrl+C / supervisor to'xtatganda tinch yakunlash
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $sig) {
                pcntl_signal($sig, fn () => $this->stop = true);
            }
        }
        Leader::syncDefaults();
        $tg->call('deleteWebhook');                          // webhook va getUpdates bir vaqtda ishlamaydi
        $tg->quiet('setMyCommands', ['commands' => [
            ['command' => 'start', 'description' => 'Boshlash / Start / Начать'],
            ['command' => 'cancel', 'description' => 'Bekor qilish / Cancel / Отмена']]]);
        $tg->quiet('setChatMenuButton', ['menu_button' => ['type' => 'commands']]);
        $this->info('Bot ishlayapti (to\'xtatish: Ctrl+C).');

        $me = $tg->quiet('getMe');
        $this->info('Bot: '.($me ? '@'.$me['username'] : 'getMe javob bermadi (token yoki tarmoq?)'));
        $offset = 0;
        $useQueue = config('queue.default') !== 'sync';
        while (! $this->stop) {
            try {
                $updates = $tg->call('getUpdates', ['offset' => $offset, 'timeout' => 2, 'allowed_updates' => ['message', 'callback_query']]);
            } catch (\Throwable $e) {
                $this->warn('getUpdates: '.$e->getMessage());
                sleep(3);
                continue;
            }
            foreach ($updates as $u) {
                $offset = $u['update_id'] + 1;
                $this->line(date('H:i:s').' update '.$u['update_id'].' '.(isset($u['callback_query']) ? 'callback '.($u['callback_query']['data'] ?? '') : 'xabar '.mb_substr((string) ($u['message']['text'] ?? '[matn emas]'), 0, 30)));
                try {
                    $bot->handle($u);
                } catch (\Throwable $e) {
                    $this->error($e->getMessage());
                    report($e);
                }
            }
            if ($useQueue) {      // albom ishlovi (kechiktirilgan joblar). --once rejimi pcntl talab qilmaydi
                try {
                    $q = app('queue')->connection();
                    for ($i = 0; $i < 50 && $q->size() > 0; $i++) {
                        $this->callSilently('queue:work', ['--once' => true, '--sleep' => 0]);
                    }
                } catch (\Throwable $e) {
                    $this->error('queue: '.$e->getMessage());
                    report($e);
                    sleep(1);
                }
            }
        }
        $this->info('Bot to\'xtatildi.');
        return self::SUCCESS;
    }
}
