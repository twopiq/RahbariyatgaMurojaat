<?php

namespace App\Console\Commands;

use App\Models\Leader;
use App\Services\Telegram;
use Illuminate\Console\Command;

class MurojaatWebhook extends Command
{
    protected $signature = 'murojaat:webhook {--delete : Webhook ni o\'chirish} {--drop : Kutilayotgan eski xabarlarni tashlab yuborish}';
    protected $description = "Telegram webhook, bot buyruqlari va menyu tugmasini sozlaydi (deploy dan keyin bir marta)";

    public function handle(Telegram $tg): int
    {
        if (! config('murojaat.bot_token')) {
            $this->error('BOT_TOKEN .env da yo\'q.');
            return self::FAILURE;
        }
        if ($this->option('delete')) {
            $tg->call('deleteWebhook', ['drop_pending_updates' => (bool) $this->option('drop')]);
            $this->info('Webhook o\'chirildi.');
            return self::SUCCESS;
        }
        Leader::syncDefaults();
        $url = rtrim((string) config('app.url'), '/').'/'.config('murojaat.prefix').'/bot/'.Telegram::webhookSecret();
        if (! str_starts_with($url, 'https://')) {
            $this->error("APP_URL https:// bilan boshlanishi kerak (hozir: {$url}). Telegram faqat HTTPS webhook qabul qiladi.");
            return self::FAILURE;
        }
        $tg->call('setWebhook', ['url' => $url, 'secret_token' => Telegram::webhookSecret(),
            'allowed_updates' => ['message', 'callback_query'], 'drop_pending_updates' => (bool) $this->option('drop')]);
        $tg->call('setMyCommands', ['commands' => [
            ['command' => 'start', 'description' => 'Boshlash / Start / Начать'],
            ['command' => 'cancel', 'description' => 'Bekor qilish / Cancel / Отмена']]]);
        if ($app = Telegram::webappUrl()) {
            $tg->call('setChatMenuButton', ['menu_button' => ['type' => 'web_app', 'text' => 'Murojaat', 'web_app' => ['url' => $app]]]);
            $this->info("Mini App: {$app}");
        } else {
            $this->warn('Mini App o\'chiq: APP_URL https:// emas.');
        }
        $this->info('Webhook o\'rnatildi: '.preg_replace('#/bot/.*#', '/bot/***', $url));
        $info = $tg->call('getWebhookInfo');
        if (! empty($info['last_error_message'])) {
            $this->warn('Oxirgi xato: '.$info['last_error_message']);
        }
        return self::SUCCESS;
    }
}
