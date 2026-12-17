<?php

namespace Tests\Feature;

use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use App\Services\Telegram;
use Illuminate\Support\Facades\Http;
use Tests\TgTestCase;

class BotTest extends TgTestCase
{
    private function setupUser(): void
    {
        TgUser::of(self::USER)->update(['lang' => 'uz', 'full_name' => 'Aliyev Vali', 'status' => 'student', 'phone' => '+998901234567']);
    }

    public function test_webhook_secret_is_checked(): void
    {
        $this->postJson('/telegram/webhook/wrong', [])->assertNotFound();
        $this->hook($this->msg(self::USER, '/start'))->assertOk();
    }

    public function test_start_language_and_menu(): void
    {
        $this->hook($this->msg(self::USER, '/start'));
        $this->assertStringContainsString('Tilni tanlang', $this->texts());
        $this->hook($this->cb(self::USER, 'lang:ru'));
        $this->assertSame('ru', TgUser::of(self::USER)->lang);
        $this->assertStringContainsString('Здравствуйте', $this->texts());
        $all = $this->sent('sendMessage');
        $last = end($all);
        $this->assertTrue(isset($last['reply_markup']['keyboard']));
    }

    public function test_full_appeal_flow_and_leader_reply(): void
    {
        Leader::where('id', 'rektor')->update(['tg_id' => self::LEADER]);
        TgUser::of(self::USER)->update(['lang' => 'uz']);

        $this->hook($this->msg(self::USER, '✍️ Murojaat yuborish'));
        $this->assertStringContainsString('Teshabayev Tulkin Zakirovich', $this->texts());
        $this->hook($this->cb(self::USER, 'L:rektor'));
        $this->assertNotEmpty($this->sent('sendPhoto') + $this->sent('sendMessage'));
        $this->hook($this->cb(self::USER, 'W:rektor'));
        $this->hook($this->msg(self::USER, 'Aliyev Vali'));
        $this->hook($this->cb(self::USER, 'S:student'));
        $this->hook($this->msg(self::USER, '90 123 45 67'));
        $u = TgUser::of(self::USER);
        $this->assertSame('+998901234567', $u->phone);
        $this->hook($this->msg(self::USER, 'Stipendiya haqida savolim bor'));
        $this->assertStringContainsString('Murojaatni tekshiring', $this->texts());
        $this->hook($this->cb(self::USER, 'go'));

        $t = Ticket::first();
        $this->assertNotNull($t);
        $this->assertSame('rektor', $t->leader_id);
        $m = Message::first();
        $this->assertTrue($m->delivered);
        $this->assertStringContainsString('Yangi murojaat #'.$t->id, $this->texts());
        $this->assertStringContainsString('Stipendiya haqida savolim bor', $this->texts());

        // rahbar: «Javob berish» tugmasi, keyin matn
        $this->hook($this->cb(self::LEADER, 'LR:'.$t->id));
        $this->hook($this->msg(self::LEADER, 'Ertaga keling'));
        $this->assertCount(1, $this->sent('copyMessage'));
        $this->assertSame(self::USER, $this->sent('copyMessage')[0]['chat_id']);
        $this->assertSame(2, Message::where('ticket_id', $t->id)->count());

        // rahbar yopadi
        $this->hook($this->cb(self::LEADER, 'LC:'.$t->id));
        $this->assertTrue($t->fresh()->closed);
        $this->assertStringContainsString('yopildi', $this->texts());
    }

    public function test_rector_appeal_goes_to_advisor_with_kind_and_site(): void
    {
        Leader::where('id', Leader::ADVISOR)->update(['tg_id' => self::LEADER]);
        config(['murojaat.site_url' => 'https://rektor.example.test/api/appeals', 'murojaat.site_token' => 'tok']);
        $this->setupUser();

        $this->hook($this->msg(self::USER, '🏛 Rektorga murojaat'));
        $this->assertStringContainsString("E'tiroz", json_encode($this->sent('sendMessage'), JSON_UNESCAPED_UNICODE));
        $this->hook($this->cb(self::USER, 'RK:etiroz'));
        $this->hook($this->msg(self::USER, 'Yotoqxona haqida e\'tirozim bor'));
        $this->hook($this->cb(self::USER, 'go'));

        $t = Ticket::first();
        $this->assertSame(Leader::ADVISOR, $t->leader_id);
        $this->assertSame('etiroz', $t->kind);
        $this->assertTrue(Message::first()->delivered);
        $this->assertStringContainsString("Yangi murojaat #{$t->id}</b> · ⚠️ E'tiroz", $this->texts());
        $toAdvisor = array_filter($this->sent('sendMessage'), fn ($x) => (int) $x['chat_id'] === self::LEADER && str_contains($x['text'], 'Yangi murojaat'));
        $this->assertCount(1, $toAdvisor);

        $site = Http::recorded(fn ($r) => str_starts_with($r->url(), 'https://rektor.example.test'))->values();
        $this->assertCount(1, $site);
        $this->assertSame('etiroz', $site[0][0]->data()['kind']);
        $this->assertSame('Yotoqxona haqida e\'tirozim bor', $site[0][0]->data()['text']);

        // maslahatchi umumiy rahbarlar ro'yxatida ko'rinmaydi, lekin admin ro'yxatida bor
        $this->hook($this->msg(self::USER, '✍️ Murojaat yuborish'));
        $all = $this->sent('sendMessage');
        $this->assertStringNotContainsString('<b>Rektor maslahatchisi</b>', end($all)['text']);
        $this->hook($this->msg(self::ADMIN, '/leaders'));
        $this->assertStringContainsString('rektor_maslahatchi', $this->texts());
    }

    public function test_pending_when_leader_not_connected_then_flushed_on_bind(): void
    {
        $this->setupUser();
        $this->hook($this->cb(self::USER, 'W:pr_oquv'));
        $this->hook($this->msg(self::USER, 'Savol'));
        $this->hook($this->cb(self::USER, 'go'));
        $this->assertFalse(Message::first()->delivered);
        $this->assertStringContainsString('hali botga ulanmagan', $this->texts());   // adminga ogohlantirish

        $code = Leader::find('pr_oquv')->code;
        $this->hook($this->msg(self::LEADER, "/start lead_$code"));
        $this->assertSame(self::LEADER, Leader::find('pr_oquv')->tg_id);
        $this->assertTrue(Message::first()->delivered);
    }

    public function test_admin_commands_and_non_admin_denied(): void
    {
        $this->hook($this->msg(self::USER, '/setname rektor uz Hacker Test'));
        $this->assertSame('Teshabayev Tulkin Zakirovich', Leader::find('rektor')->name_uz);

        $this->hook($this->msg(self::ADMIN, '/setname rektor uz Yangi Ism Sharif'));
        $this->assertSame('Yangi Ism Sharif', Leader::find('rektor')->name_uz);
        $this->hook($this->msg(self::ADMIN, "/setpost rektor ru Новая должность"));
        $this->assertSame('Новая должность', Leader::find('rektor')->post_ru);

        $this->hook($this->msg(self::ADMIN, '/bind rektor 777'));
        $this->assertSame(777, Leader::find('rektor')->tg_id);
        $this->hook($this->msg(self::ADMIN, '/ban '.self::USER));
        $this->assertTrue(TgUser::of(self::USER)->banned);
        $this->hook($this->msg(self::ADMIN, '/stats'));
        $this->assertStringContainsString('Foydalanuvchilar', $this->texts());
        $this->hook($this->msg(self::ADMIN, '/leaders'));
        $this->assertStringContainsString('start=lead_', $this->texts());
    }

    public function test_album_is_one_appeal_and_archive(): void
    {
        Leader::where('id', 'rektor')->update(['tg_id' => self::LEADER]);
        $this->setupUser();
        $this->hook($this->cb(self::USER, 'W:rektor'));
        $photo = fn () => $this->msg(self::USER, '', ['text' => null, 'photo' => [['file_id' => 'f']], 'media_group_id' => 'g1']);
        foreach ([1, 2, 3] as $i) {
            $m = $photo(); unset($m['message']['text']);
            $this->hook($m);          // queue=sync: birinchi job darhol; qolganlari "kech kelgan" bo'ladi
        }
        $this->assertStringContainsString('Murojaatni tekshiring', $this->texts());
        $this->hook($this->cb(self::USER, 'go'));
        $this->assertSame(1, Ticket::count());

        // arxiv: admin yil -> oy -> kun -> murojaat
        $this->hook($this->msg(self::ADMIN, '/murojaatlar'));
        $y = now()->addHours(5)->format('Y');
        $this->hook($this->cb(self::ADMIN, "A:m:$y"));
        $this->hook($this->cb(self::ADMIN, 'A:d:'.now()->addHours(5)->format('Y-m')));
        $this->hook($this->cb(self::ADMIN, 'A:t:'.now()->addHours(5)->format('Y-m-d')));
        $this->hook($this->cb(self::ADMIN, 'A:v:'.Ticket::first()->id));
        $this->assertStringContainsString('Murojaat #'.Ticket::first()->id, $this->texts());
        // oddiy foydalanuvchi arxivni ko'ra olmaydi
        $this->hook($this->msg(self::USER, '/murojaatlar'));
        $this->assertStringContainsString('faqat adminlar', $this->texts());
    }

    public function test_search_fallback(): void
    {
        $this->setupUser();
        $this->hook($this->msg(self::USER, 'kamilova'));
        $this->assertStringContainsString('Kamilova', $this->texts());
    }

    public function test_start_never_deletes_users_message_and_new_screen_is_sent_before_old_is_deleted(): void
    {
        TgUser::of(self::USER)->update(['lang' => 'uz']);
        $start = $this->msg(self::USER, '/start');
        $this->hook($start);
        $this->assertSame([], $this->sent('deleteMessage'), 'birinchi /start da hech narsa o\'chmaydi');
        $first = $this->mid;                       // botning birinchi ekrani
        $this->hook($this->msg(self::USER, '🏛 Rektorga murojaat'));
        $deleted = array_column($this->sent('deleteMessage'), 'message_id');
        $this->assertNotContains($start['message']['message_id'], $deleted, 'foydalanuvchi xabari o\'chirilmasin');
        // tartib: yangi ekran yuborilgach eskisi o'chadi
        $methods = Http::recorded()->map(fn ($p) => basename(parse_url($p[0]->url(), PHP_URL_PATH)))->values()->all();
        $lastDelete = array_search('deleteMessage', array_reverse($methods, true));
        $this->assertSame('sendMessage', $methods[$lastDelete - 1] ?? null);
    }

    public function test_clean_chat_can_be_switched_off(): void
    {
        config(['murojaat.clean_chat' => false]);
        TgUser::of(self::USER)->update(['lang' => 'uz']);
        $this->hook($this->msg(self::USER, '/start'));
        $this->hook($this->msg(self::USER, '🏛 Rektorga murojaat'));
        $this->assertSame([], $this->sent('deleteMessage'));
    }
}
