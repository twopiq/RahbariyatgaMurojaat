<?php

namespace Tests\Feature;

use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TgTestCase;

class SiteTest extends TgTestCase
{
    private function payload(array $over = []): array
    {
        return $over + ['kind' => 'etiroz', 'who' => 'student', 'text' => "Yotoqxonada issiq suv yo'q", 'name' => 'Aliyev Vali', 'phone' => '90 123 45 67'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        RateLimiter::clear('rector-site:127.0.0.1');
        Leader::where('id', Leader::ADVISOR)->update(['tg_id' => self::LEADER]);
    }

    public function test_language_chooser_then_form(): void
    {
        $this->get('/')->assertOk()->assertSee('Tilni tanlang');
        $this->get('/?lang=oz')->assertOk()->assertSee('Ректорга мурожаат');
        $this->get('/')->assertOk()->assertSee('Эътироз')->assertSee('Сўровнома');     // til sessiyada saqlanadi
        $this->get('/?lang=ru')->assertSee('Обращение к ректору');
    }

    public function test_submit_creates_ticket_delivers_to_advisor_with_file(): void
    {
        $this->get('/?lang=uz');
        $res = $this->post('/', $this->payload(['files' => [UploadedFile::fake()->create('Ariza.pdf', 100, 'application/pdf')]]));
        $t = Ticket::first();
        $this->assertNotNull($t);
        $res->assertRedirect(route('site.done', $t->track_code));
        $this->assertSame('web', $t->source);
        $this->assertSame('etiroz', $t->kind);
        $this->assertSame('student', $t->status);
        $this->assertSame('+998901234567', $t->phone);
        $this->assertNull($t->user_id);
        $this->assertSame(Leader::ADVISOR, $t->leader_id);
        $this->assertCount(1, $t->files);
        Storage::disk('local')->assertExists($t->files[0]->path);

        $toAdvisor = array_filter($this->sent('sendMessage'), fn ($x) => (int) $x['chat_id'] === self::LEADER && str_contains($x['text'], 'sayt orqali'));
        $this->assertCount(1, $toAdvisor);
        $this->assertCount(1, $this->sent('sendDocument'));
        $this->assertTrue(Message::first()->delivered);

        $this->get(route('site.done', $t->track_code))->assertOk()->assertSee($t->track_code)->assertSee('start=web_'.$t->track_code, false);
    }

    public function test_done_page_requires_the_session_that_submitted(): void
    {
        $this->post('/', $this->payload());
        $code = Ticket::first()->track_code;
        $this->flushSession();
        $this->get(route('site.done', $code))->assertRedirect(route('site.index'));
    }

    public function test_validation_and_honeypot(): void
    {
        $this->get('/?lang=uz');
        $this->post('/', $this->payload(['text' => 'ikki so\'z']))->assertSessionHasErrors('text');
        $this->post('/', $this->payload(['phone' => '123']))->assertSessionHasErrors('phone');
        $this->post('/', $this->payload(['who' => null]))->assertSessionHasErrors('who');
        $this->post('/', $this->payload(['files' => [UploadedFile::fake()->create('virus.exe', 10)]]))->assertSessionHasErrors('files');
        $this->post('/', $this->payload(['website' => 'http://spam']))->assertRedirect(route('site.index'));
        $this->assertSame(0, Ticket::count());
    }

    public function test_rate_limit_per_ip(): void
    {
        config(['murojaat.max_per_hour' => 2]);
        $this->get('/?lang=uz');
        $this->post('/', $this->payload());
        $this->post('/', $this->payload());
        $this->post('/', $this->payload())->assertSessionHasErrors('limit');
        $this->assertSame(2, Ticket::count());
    }

    public function test_status_page_needs_code_and_phone_and_shows_text_reply(): void
    {
        $this->get('/?lang=uz');
        $this->post('/', $this->payload());
        $t = Ticket::first();

        $this->post('/status', ['code' => $t->track_code, 'phone' => '+998900000000'])->assertSee("topilmadi");
        $this->post('/status', ['code' => $t->track_code, 'phone' => '90 123 45 67'])->assertRedirect("/status/{$t->track_code}");
        $this->get("/status/{$t->track_code}")->assertSee("Hozircha javob yo'q");

        // maslahatchi javob yozadi (Telegramga ulanmagan murojaatchi -> sayt sahifasida ko'rinadi)
        $this->hook($this->cb(self::LEADER, 'LR:'.$t->id));
        $this->hook($this->msg(self::LEADER, 'Masala o\'rganiladi, 3 kunda hal qilinadi'));
        $this->assertSame([], $this->sent('copyMessage'));
        $this->assertStringContainsString('saytdagi holat sahifasida', $this->texts());
        $this->post('/status', ['code' => strtolower($t->track_code), 'phone' => '+998901234567'])->assertRedirect();
        $this->get("/status/{$t->track_code}")
            ->assertSee('3 kunda hal qilinadi')->assertSee('start=web_'.$t->track_code, false);
    }

    public function test_status_detail_needs_session_and_comment_reaches_advisor(): void
    {
        $this->post('/', $this->payload());
        $t = Ticket::first();
        // kod + telefon tasdiqlanmagan sessiya: kirish yo'q
        $this->get("/status/{$t->track_code}")->assertRedirect('/status');
        $this->post("/status/{$t->track_code}/comment", ['comment' => 'salom'])->assertRedirect('/status');

        $this->post('/status', ['code' => $t->track_code, 'phone' => '+998901234567'])->assertRedirect();
        $this->hook($this->cb(self::LEADER, 'AC:'.$t->id));
        $this->assertSame('accepted', $t->fresh()->state);
        $this->post("/status/{$t->track_code}/comment", ['comment' => 'Qo\'shimcha: hujjat tayyor'])->assertRedirect();
        $this->get("/status/{$t->track_code}")->assertSee('hujjat tayyor');
        $this->assertSame(2, Message::where('ticket_id', $t->id)->where('sender', 'user')->count());

        // yopilgan murojaatga izoh yozib bo'lmaydi
        $t->update(['closed' => true]);
        $this->post("/status/{$t->track_code}/comment", ['comment' => 'yana savol'])->assertSessionHasErrors('comment');
        $this->assertSame(2, Message::where('ticket_id', $t->id)->where('sender', 'user')->count());
    }

    public function test_advisor_media_reply_to_unlinked_web_user_is_refused(): void
    {
        $this->post('/', $this->payload());
        $t = Ticket::first();
        $this->hook($this->cb(self::LEADER, 'LR:'.$t->id));
        $photo = $this->msg(self::LEADER, '', ['photo' => [['file_id' => 'f']]]);
        unset($photo['message']['text']);
        $this->hook($photo);
        $this->assertStringContainsString('faqat matnli javob', $this->texts());
        $this->assertSame(1, Message::where('ticket_id', $t->id)->count());
    }

    public function test_link_to_telegram_then_replies_go_through_bot(): void
    {
        $this->post('/', $this->payload());
        $t = Ticket::first();
        $this->hook($this->cb(self::LEADER, 'LR:'.$t->id));
        $this->hook($this->msg(self::LEADER, 'Avval yozilgan javob'));        // ulanishdan oldin (saytda saqlanadi)

        $this->hook($this->msg(self::USER, '/start web_'.$t->track_code));
        $t = $t->fresh();
        $this->assertSame(self::USER, $t->user_id);
        $this->assertSame('Aliyev Vali', TgUser::of(self::USER)->full_name);
        $this->assertStringContainsString('Telegramga ulandi', $this->texts());
        $this->assertStringContainsString('Avval yozilgan javob', $this->texts());   // kechikkan javob botga yuboriladi

        // endi javob to'g'ridan-to'g'ri botga boradi
        $this->hook($this->cb(self::LEADER, 'LR:'.$t->id));
        $this->hook($this->msg(self::LEADER, 'Ikkinchi javob'));
        $this->assertCount(1, $this->sent('copyMessage'));
        $this->assertSame(self::USER, $this->sent('copyMessage')[0]['chat_id']);

        // boshqa odam bu murojaatni ulab ololmaydi
        $this->hook($this->msg(333, '/start web_'.$t->track_code));
        $this->assertSame(self::USER, $t->fresh()->user_id);
        $this->hook($this->msg(333, '/start web_NOSUCH11'));
    }
}
