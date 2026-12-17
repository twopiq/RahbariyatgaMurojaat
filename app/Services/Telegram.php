<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Telegram Bot API (HTTP). Kutubxonasiz, Laravel Http orqali. */
class Telegram
{
    public function call(string $method, array $params = [], array $files = []): mixed
    {
        $token = config('murojaat.bot_token');
        if (! $token) {
            throw new TelegramError('BOT_TOKEN berilmagan (.env)');
        }
        $url = "https://api.telegram.org/bot{$token}/{$method}";
        $req = Http::timeout(35);
        if ($files) {
            $form = [];
            foreach ($params as $k => $v) {
                $form[$k] = is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? (int) $v : (string) $v);
            }
            foreach ($files as $field => [$content, $name]) {
                $req = $req->attach($field, $content, $name);
            }
            $res = $req->post($url, $form);
        } else {
            $res = $req->asJson()->post($url, $params);
        }
        $j = $res->json();
        if (! ($j['ok'] ?? false)) {
            throw new TelegramError($j['description'] ?? ('http '.$res->status()), (int) ($j['error_code'] ?? $res->status()));
        }
        return $j['result'];
    }

    /** Xato bo'lsa null qaytaradi (jim) */
    public function quiet(string $method, array $params = []): mixed
    {
        try {
            return $this->call($method, $params);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function send(int $chat, string $text, ?array $kb = null, array $extra = []): array
    {
        $p = ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true]] + $extra;
        if ($kb) {
            $p['reply_markup'] = $kb;
        }
        return $this->call('sendMessage', $p);
    }

    public function delete(int $chat, int $id): void
    {
        $this->quiet('deleteMessage', ['chat_id' => $chat, 'message_id' => $id]);
    }

    public function copy(int $to, int $from, int $msg, ?array $kb = null): array
    {
        $p = ['chat_id' => $to, 'from_chat_id' => $from, 'message_id' => $msg];
        if ($kb) {
            $p['reply_markup'] = $kb;
        }
        return $this->call('copyMessage', $p);
    }

    /** @return array[] yuborilgan xabarlar ({message_id}) */
    public function copyMany(int $to, int $from, array $ids): array
    {
        return $this->call('copyMessages', ['chat_id' => $to, 'from_chat_id' => $from, 'message_ids' => array_values($ids)]);
    }

    public function answer(string $cbId, ?string $text = null): void
    {
        $this->quiet('answerCallbackQuery', array_filter(['callback_query_id' => $cbId, 'text' => $text]));
    }

    /** Mini App to'liq manzili (HTTPS bo'lishi shart) yoki null */
    public static function webappUrl(): ?string
    {
        $u = config('murojaat.webapp_url') ?: rtrim((string) config('app.url'), '/').'/'.config('murojaat.prefix');
        $u = rtrim($u, '/').'/';
        return str_starts_with($u, 'https://') ? $u : null;
    }

    public static function webhookSecret(): string
    {
        return config('murojaat.webhook_secret') ?: substr(hash_hmac('sha256', 'webhook', (string) config('murojaat.bot_token')), 0, 32);
    }
}
