<?php

namespace Tests;

use App\Models\Leader;
use App\Services\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Telegram API soxtalashtiriladi (Http::fake); yuborilgan so'rovlar tekshiriladi. */
abstract class TgTestCase extends TestCase
{
    use RefreshDatabase;

    protected int $mid = 1000;
    protected const ADMIN = 900;
    protected const USER = 111;
    protected const LEADER = 222;

    protected function setUp(): void
    {
        parent::setUp();
        config(['murojaat.bot_token' => '123456:TESTTOKEN', 'murojaat.admin_ids' => [self::ADMIN],
            'murojaat.bot_username' => 'test_bot', 'murojaat.test_mode' => false, 'app.url' => 'https://example.test']);
        Cache::flush();
        Leader::syncDefaults();
        Http::fake(function (HttpRequest $r) {
            $method = basename(parse_url($r->url(), PHP_URL_PATH));
            $res = match ($method) {
                'copyMessages' => array_map(fn ($i) => ['message_id' => ++$this->mid], $r->data()['message_ids'] ?? []),
                'getMe' => ['username' => 'test_bot'],
                'deleteMessage', 'answerCallbackQuery', 'editMessageText', 'editMessageReplyMarkup' => true,
                default => ['message_id' => ++$this->mid],
            };
            return Http::response(['ok' => true, 'result' => $res]);
        });
    }

    protected function hook(array $update)
    {
        return $this->postJson('/telegram/webhook/'.Telegram::webhookSecret(), $update);
    }

    protected function msg(int $uid, string $text, array $extra = []): array
    {
        return ['update_id' => ++$this->mid, 'message' => array_merge([
            'message_id' => ++$this->mid, 'from' => ['id' => $uid, 'username' => "u$uid", 'first_name' => 'T'],
            'chat' => ['id' => $uid, 'type' => 'private'], 'date' => time(), 'text' => $text], $extra)];
    }

    protected function cb(int $uid, string $data): array
    {
        return ['update_id' => ++$this->mid, 'callback_query' => ['id' => 'cb'.++$this->mid, 'from' => ['id' => $uid, 'username' => "u$uid"],
            'data' => $data, 'message' => ['message_id' => ++$this->mid, 'chat' => ['id' => $uid, 'type' => 'private'], 'text' => 'x']]];
    }

    /** Berilgan Telegram metodiga yuborilgan so'rovlar */
    protected function sent(string $method): array
    {
        return Http::recorded()->filter(fn ($p) => str_ends_with($p[0]->url(), "/$method"))
            ->map(fn ($p) => $p[0]->data())->values()->all();
    }

    protected function texts(string $method = 'sendMessage'): string
    {
        return implode("\n---\n", array_map(fn ($d) => $d['text'] ?? $d['caption'] ?? '', $this->sent($method)));
    }
}
