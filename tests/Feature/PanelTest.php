<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TgTestCase;

class PanelTest extends TgTestCase
{
    private User $mod;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        RateLimiter::clear('rector-site:127.0.0.1');
        Leader::where('id', Leader::ADVISOR)->update(['tg_id' => self::LEADER]);
        $this->mod = User::create(['name' => 'Maslahatchi', 'email' => 'mod@t.uz', 'password' => 'secret-pass-1', 'role' => 'moderator', 'tg_id' => self::LEADER]);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@t.uz', 'password' => 'secret-pass-2', 'role' => 'admin']);
    }

    private function webTicket(array $over = []): Ticket
    {
        $this->get('/?lang=uz');
        $this->post('/', $over + ['kind' => 'taklif', 'who' => 'staff', 'text' => 'Kutubxona vaqti uzaytirilsin', 'name' => 'Karimov Anvar', 'phone' => '91 555 44 33']);
        return Ticket::latest('id')->first();
    }

    public function test_guest_redirected_and_login_rules(): void
    {
        $this->get('/panel')->assertRedirect(route('panel.login'));
        $this->post('/panel/login', ['email' => 'mod@t.uz', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/panel/login', ['email' => 'mod@t.uz', 'password' => 'secret-pass-1'])->assertRedirect(route('panel.index'));
        $this->assertTrue(AuditLog::where('action', 'login')->exists());
        $this->assertTrue(AuditLog::where('action', 'login.failed')->exists());

        $this->mod->update(['active' => false]);
        auth()->logout();
        $this->post('/panel/login', ['email' => 'mod@t.uz', 'password' => 'secret-pass-1'])->assertSessionHasErrors('email');
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/panel/login', ['email' => 'x@t.uz', 'password' => 'bad']);
        }
        $this->post('/panel/login', ['email' => 'x@t.uz', 'password' => 'bad'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Juda', session('errors')->first('email'));
    }

    public function test_moderator_sees_content_and_can_accept_reply_close(): void
    {
        $t = $this->webTicket();
        $this->actingAs($this->mod);

        $this->get('/panel')->assertOk()->assertSee('Karimov Anvar');
        $this->get("/panel/tickets/{$t->id}")->assertOk()->assertSee('Kutubxona vaqti uzaytirilsin')->assertSee('+998915554433');

        $this->post("/panel/tickets/{$t->id}/accept")->assertRedirect();
        $t->refresh();
        $this->assertSame('accepted', $t->state);
        $this->assertSame($this->mod->id, $t->assigned_to);
        $this->post("/panel/tickets/{$t->id}/accept");                              // ikkinchi marta: o'zgarmaydi
        $this->assertSame('accepted', $t->fresh()->state);

        $this->post("/panel/tickets/{$t->id}/reply", ['text' => 'Taklifingiz qabul qilindi', 'files' => [UploadedFile::fake()->create('javob.pdf', 50, 'application/pdf')]])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame('answered', $t->state);
        $r = Message::where('ticket_id', $t->id)->where('sender', 'leader')->first();
        $this->assertSame('Taklifingiz qabul qilindi', $r->text);
        $this->assertCount(1, $t->files()->where('message_id', $r->id)->get());

        $this->post("/panel/tickets/{$t->id}/note", ['body' => 'Ichki: rektorga aytildi']);
        $this->assertSame(1, $t->notes()->count());

        $this->post("/panel/tickets/{$t->id}/close");
        $t->refresh();
        $this->assertTrue($t->closed);
        $this->assertSame('closed', $t->state);
        $this->post("/panel/tickets/{$t->id}/reply", ['text' => 'yopiqqa'])->assertSessionHasErrors('text');
        $this->post("/panel/tickets/{$t->id}/reopen");
        $this->assertFalse($t->fresh()->closed);
        $this->assertSame('in_progress', $t->fresh()->state);
        foreach (['ticket.view', 'ticket.accept', 'ticket.reply', 'ticket.note', 'ticket.close', 'ticket.reopen'] as $a) {
            $this->assertTrue(AuditLog::where('action', $a)->exists(), $a);
        }
    }

    public function test_admin_sees_list_but_content_only_after_reveal_with_reason(): void
    {
        $t = $this->webTicket();
        $this->actingAs($this->admin);

        $this->get('/panel')->assertOk()->assertDontSee('Karimov Anvar')->assertSee('<b>#'.$t->id.'</b>', false);
        $this->get("/panel/tickets/{$t->id}")->assertOk()->assertDontSee('Kutubxona vaqti')->assertDontSee('Karimov Anvar')->assertSee('yopiq');
        $this->post("/panel/tickets/{$t->id}/reply", ['text' => 'ruxsatsiz'])->assertForbidden();
        $this->post("/panel/tickets/{$t->id}/reveal", ['reason' => 'qisqa'])->assertSessionHasErrors('reason');

        $this->post("/panel/tickets/{$t->id}/reveal", ['reason' => 'Shikoyat bo\'yicha tekshiruv']);
        $this->get("/panel/tickets/{$t->id}")->assertSee('Kutubxona vaqti uzaytirilsin');
        $log = AuditLog::where('action', 'ticket.reveal')->first();
        $this->assertSame($t->id, $log->ticket_id);
        $this->assertStringContainsString('tekshiruv', $log->meta);
    }

    public function test_moderator_cannot_see_other_advisors_tickets_and_files_are_protected(): void
    {
        $t = $this->webTicket();
        $t->update(['leader_id' => 'rektor']);                                       // boshqa qabul qiluvchi
        $this->actingAs($this->mod)->get("/panel/tickets/{$t->id}")->assertNotFound();
        $this->get('/panel')->assertDontSee('<b>#'.$t->id.'</b>', false);

        $t->update(['leader_id' => Leader::ADVISOR]);
        $f = $t->files()->create(['path' => "appeals/{$t->id}/x.pdf", 'name' => 'x.pdf', 'size' => 10]);
        Storage::disk('local')->put($f->path, 'PDF');
        $this->get("/panel/files/{$f->id}")->assertOk();
        $this->actingAs($this->admin)->get("/panel/files/{$f->id}")->assertForbidden();
        auth()->logout();
        $this->get("/panel/files/{$f->id}")->assertRedirect(route('panel.login'));
    }

    public function test_panel_reply_goes_to_telegram_when_linked(): void
    {
        $t = $this->webTicket();
        $this->hook($this->msg(self::USER, '/start web_'.$t->track_code));
        $this->actingAs($this->mod)->post("/panel/tickets/{$t->id}/reply", ['text' => 'Panel orqali javob']);
        $texts = array_filter($this->sent('sendMessage'), fn ($x) => (int) $x['chat_id'] === self::USER && str_contains($x['text'], 'Panel orqali javob'));
        $this->assertCount(1, $texts);
        $this->assertTrue(Message::where('ticket_id', $t->id)->where('sender', 'leader')->first()->delivered);
    }

    public function test_state_and_closed_stay_in_sync_and_applicant_created(): void
    {
        $t = $this->webTicket();
        $this->assertSame('new', $t->state);
        $this->assertNotNull($t->applicant_id);
        $t->update(['closed' => true]);
        $this->assertSame('closed', $t->fresh()->state);
        $t->update(['state' => 'accepted']);
        $this->assertFalse($t->fresh()->closed);
        $t2 = $this->webTicket(['phone' => '91 555 44 33']);                          // bir telefon: bitta murojaatchi
        $this->assertSame($t->applicant_id, $t2->applicant_id);
        $this->assertSame(1, \App\Models\Applicant::count());
    }

    public function test_user_command_creates_staff(): void
    {
        $this->artisan('murojaat:user', ['email' => 'new@t.uz', 'role' => 'moderator', '--password' => 'long-password-1', '--tg' => '555'])->assertSuccessful();
        $u = User::where('email', 'new@t.uz')->first();
        $this->assertTrue($u->isModerator());
        $this->assertSame(555, (int) $u->tg_id);
        $this->artisan('murojaat:user', ['email' => 'bad@t.uz', 'role' => 'moderator', '--password' => 'short'])->assertFailed();
    }
}
