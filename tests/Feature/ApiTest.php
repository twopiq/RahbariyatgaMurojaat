<?php

namespace Tests\Feature;

use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use Tests\TgTestCase;

class ApiTest extends TgTestCase
{
    private const P = '/tg/murojaat';

    /** Telegram Mini App initData (to'g'ri imzo bilan) */
    private function init(int $uid, ?int $authDate = null): string
    {
        $f = ['auth_date' => (string) ($authDate ?? time()), 'query_id' => 'AAH', 'user' => json_encode(['id' => $uid, 'first_name' => 'Test', 'username' => "u$uid", 'language_code' => 'uz'])];
        ksort($f);
        $check = implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($f), $f));
        $secret = hash_hmac('sha256', config('murojaat.bot_token'), 'WebAppData', true);
        $f['hash'] = hash_hmac('sha256', $check, $secret);
        return http_build_query($f);
    }

    private function as(int $uid): array { return ['X-Init-Data' => $this->init($uid)]; }

    public function test_page_and_health_and_cards(): void
    {
        $this->get(self::P.'/')->assertOk()->assertSee('BOT_USERNAME', false);
        $this->get(self::P.'/health')->assertOk();
        $this->get(self::P.'/cards/02.jpg')->assertOk();
        $this->get(self::P.'/cards/nope.jpg')->assertNotFound();
        $r = $this->get(self::P.'/');
        $this->assertEmpty($r->headers->getCookies(), 'Mini App cookie/sessiya ishlatmasligi kerak');
    }

    public function test_auth_required_and_validated(): void
    {
        $this->getJson(self::P.'/api/bootstrap')->assertStatus(401)->assertJson(['error' => 'auth']);
        $this->getJson(self::P.'/api/bootstrap', ['X-Init-Data' => 'user=%7B%22id%22%3A1%7D&hash=bad'])->assertStatus(401);
        $this->getJson(self::P.'/api/bootstrap', ['X-Init-Data' => $this->init(self::USER, time() - 86400 * 3)])->assertStatus(401);
        $r = $this->getJson(self::P.'/api/bootstrap', $this->as(self::USER))->assertOk();
        $this->assertCount(13, $r->json('leaders'));
        $this->assertFalse($r->json('roles.admin'));
        $this->assertTrue($this->getJson(self::P.'/api/bootstrap', $this->as(self::ADMIN))->json('roles.admin'));
        // query orqali (SSE uchun)
        $this->getJson(self::P.'/api/bootstrap?init='.urlencode($this->init(self::USER)))->assertOk();
    }

    public function test_profile_ticket_chat_close_flow(): void
    {
        Leader::where('id', 'rektor')->update(['tg_id' => self::LEADER]);
        $h = $this->as(self::USER);
        $this->postJson(self::P.'/api/profile', ['full_name' => 'A'], $h)->assertStatus(400)->assertJson(['error' => 'name']);
        $this->postJson(self::P.'/api/profile', ['phone' => '123'], $h)->assertStatus(400)->assertJson(['error' => 'phone']);
        $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'Salom'], $h)->assertStatus(400)->assertJson(['error' => 'profile']);
        $this->postJson(self::P.'/api/profile', ['full_name' => 'Aliyev Vali', 'status' => 'student', 'phone' => '+998 90 123 45 67', 'lang' => 'uz'], $h)->assertOk();
        $this->assertSame('+998901234567', TgUser::of(self::USER)->phone);

        $r = $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'Murojaat matni'], $h)->assertOk();
        $id = $r->json('id');
        $this->assertTrue($r->json('delivered'));
        $this->assertStringContainsString('Murojaat matni', $this->texts());

        // foydalanuvchi yana yozadi, rahbar (Mini App orqali) javob beradi
        $this->postJson(self::P."/api/tickets/$id/messages", ['text' => 'Qo\'shimcha'], $h)->assertOk();
        $lh = $this->as(self::LEADER);
        $this->getJson(self::P."/api/tickets/$id", $lh)->assertOk()->assertJsonPath('ticket.role', 'leader')->assertJsonPath('ticket.appellant.name', 'Aliyev Vali');
        $this->postJson(self::P."/api/tickets/$id/messages", ['text' => 'Javobim'], $lh)->assertOk()->assertJson(['delivered' => true]);
        $this->assertStringContainsString('Javobim', $this->texts());

        $g = $this->getJson(self::P."/api/tickets/$id", $h)->assertOk();
        $this->assertSame(['user', 'user', 'leader'], array_column($g->json('messages'), 'from'));
        $after = $g->json('messages.1.id');
        $this->assertCount(1, $this->getJson(self::P."/api/tickets/$id?after=$after", $h)->json('messages'));

        // begona kishi ko'ra olmaydi
        $this->getJson(self::P."/api/tickets/$id", $this->as(555))->assertStatus(403);
        // ro'yxatlar
        $this->assertCount(1, $this->getJson(self::P.'/api/tickets?box=mine', $h)->json('tickets'));
        $this->assertCount(1, $this->getJson(self::P.'/api/tickets?box=inbox', $lh)->json('tickets'));
        $this->assertCount(0, $this->getJson(self::P.'/api/tickets?box=inbox', $h)->json('tickets'));
        $this->assertCount(1, $this->getJson(self::P.'/api/tickets?box=all', $this->as(self::ADMIN))->json('tickets'));

        // yopish: faqat rahbar
        $this->postJson(self::P."/api/tickets/$id/close", [], $h)->assertStatus(403);
        $this->postJson(self::P."/api/tickets/$id/close", [], $lh)->assertOk();
        $this->assertTrue(Ticket::find($id)->closed);
        $this->postJson(self::P."/api/tickets/$id/messages", ['text' => 'x'], $h)->assertStatus(409);
    }

    public function test_rate_limit_and_ban(): void
    {
        $h = $this->as(self::USER);
        TgUser::of(self::USER)->update(['full_name' => 'Aliyev Vali', 'status' => 'student', 'phone' => '+998901234567']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => "m$i"], $h)->assertOk();
        }
        $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'm6'], $h)->assertStatus(429);
        TgUser::of(self::USER)->update(['banned' => true]);
        $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'm7'], $h)->assertStatus(403);
    }

    public function test_archive_permissions_and_levels(): void
    {
        Leader::where('id', 'rektor')->update(['tg_id' => self::LEADER]);
        TgUser::of(self::USER)->update(['full_name' => 'Aliyev Vali', 'status' => 'student', 'phone' => '+998901234567']);
        $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'a'], $this->as(self::USER))->assertOk();
        $this->postJson(self::P.'/api/tickets', ['leader' => 'pr_oquv', 'text' => 'b'], $this->as(self::USER))->assertOk();
        $this->getJson(self::P.'/api/archive', $this->as(self::USER))->assertStatus(403);

        $a = $this->as(self::ADMIN);
        $y = now()->addHours(5)->format('Y');
        $mo = now()->addHours(5)->format('m');
        $d = now()->addHours(5)->format('d');
        $this->assertSame(2, $this->getJson(self::P.'/api/archive', $a)->json('items.0.n'));
        $this->assertSame($mo, $this->getJson(self::P."/api/archive?y=$y", $a)->json('items.0.k'));
        $this->assertSame($d, $this->getJson(self::P."/api/archive?y=$y&m=$mo", $a)->json('items.0.k'));
        $this->assertCount(2, $this->getJson(self::P."/api/archive?y=$y&m=$mo&d=$d", $a)->json('tickets'));
        // rahbar faqat o'zinikini ko'radi
        $lh = $this->as(self::LEADER);
        $this->assertSame(1, $this->getJson(self::P.'/api/archive', $lh)->json('items.0.n'));
        $this->assertCount(1, $this->getJson(self::P."/api/archive?y=$y&m=$mo&d=$d", $lh)->json('tickets'));
    }

    public function test_admin_edit_leader_and_photo(): void
    {
        $this->putJson(self::P.'/api/admin/leaders/rektor', ['name' => ['uz' => 'X Y Z']], $this->as(self::USER))->assertStatus(403);
        $a = $this->as(self::ADMIN);
        $this->putJson(self::P.'/api/admin/leaders/rektor', ['name' => ['uz' => 'Yangi Rektor Ismi', 'en' => 'New Rector'], 'post' => ['uz' => 'Rektor (v.b.)']], $a)->assertOk();
        $l = Leader::find('rektor');
        $this->assertSame('Yangi Rektor Ismi', $l->name_uz);
        $this->assertSame('Rektor (v.b.)', $l->short_uz);
        $this->putJson(self::P.'/api/admin/leaders/rektor', ['name' => ['uz' => 'A']], $a)->assertStatus(400)->assertJson(['error' => 'bad_name_uz']);
        $this->getJson(self::P.'/api/admin/leaders/rektor', $a)->assertOk()->assertJsonPath('name.en', 'New Rector');

        // 1000x700 (keng) PNG -> 4:5 JPEG
        $im = imagecreatetruecolor(1000, 700);
        imagefill($im, 0, 0, imagecolorallocate($im, 20, 120, 110));
        ob_start(); imagepng($im); $png = ob_get_clean();
        $r = $this->call('POST', self::P.'/api/admin/leaders/rektor/photo', [], [], [], ['HTTP_X_INIT_DATA' => $this->init(self::ADMIN), 'CONTENT_TYPE' => 'image/png'], $png)->assertOk();
        $name = $r->json('photo');
        $this->assertStringStartsWith('/cards/rektor-', $name);
        $path = Leader::cardPath(basename($name));
        $this->assertFileExists($path);
        [$w, $h] = getimagesize($path);
        $this->assertEqualsWithDelta(0.8, $w / $h, 0.01);
        $this->get(self::P.$name)->assertOk();
        $this->call('POST', self::P.'/api/admin/leaders/rektor/photo', [], [], [], ['HTTP_X_INIT_DATA' => $this->init(self::ADMIN)], 'not an image')->assertStatus(400)->assertJson(['error' => 'bad_format']);
        @unlink($path);
    }

    public function test_sse_stream_signals_new_message(): void
    {
        config(['murojaat.sse_seconds' => 1]);
        Leader::where('id', 'rektor')->update(['tg_id' => self::LEADER]);
        TgUser::of(self::USER)->update(['full_name' => 'Aliyev Vali', 'status' => 'student', 'phone' => '+998901234567']);
        $id = $this->postJson(self::P.'/api/tickets', ['leader' => 'rektor', 'text' => 'a'], $this->as(self::USER))->json('id');
        $r = $this->get(self::P."/api/tickets/$id/stream?init=".urlencode($this->init(self::USER)));
        $r->assertOk();
        $this->assertStringContainsString('text/event-stream', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('event: hello', $r->streamedContent());
        $this->get(self::P."/api/tickets/$id/stream?init=".urlencode($this->init(555)))->assertStatus(403);
    }
}
