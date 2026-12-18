<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TgTestCase;

class PanelUsersTest extends TgTestCase
{
    private User $admin;
    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@t.uz', 'password' => 'secret-pass-2', 'role' => 'admin', 'tg_id' => 999]);
        $this->mod = User::create(['name' => 'Moderator', 'email' => 'mod@t.uz', 'password' => 'secret-pass-1', 'role' => 'moderator', 'tg_id' => 555]);
    }

    public function test_only_admin_sees_users_section(): void
    {
        $this->actingAs($this->mod)->get('/panel/users')->assertForbidden();
        $this->actingAs($this->admin)->get('/panel/users')->assertOk()->assertSee('Foydalanuvchilar')->assertSee('mod@t.uz');
        $this->actingAs($this->admin)->get('/panel/users?q=Moder')->assertOk()->assertSee('mod@t.uz')->assertDontSee('admin@t.uz');
    }

    public function test_create_user_generates_one_time_password_that_works(): void
    {
        $res = $this->actingAs($this->admin)->post('/panel/users', ['name' => 'Yangi Xodim', 'email' => 'NEW@t.uz', 'role' => 'moderator', 'tg_id' => '777']);
        $u = User::where('email', 'new@t.uz')->first();
        $this->assertNotNull($u);
        $res->assertRedirect(route('panel.users.edit', $u))->assertSessionHas('newpass');
        $pass = session('newpass');
        $this->assertGreaterThanOrEqual(12, strlen($pass));
        $this->assertTrue(Hash::check($pass, $u->password));
        $this->assertTrue($u->active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);
        $this->assertStringNotContainsString($pass, (string) AuditLog::where('action', 'user.created')->value('meta'));
    }

    public function test_admin_requires_telegram_id_and_email_unique(): void
    {
        $this->actingAs($this->admin)->post('/panel/users', ['name' => 'X', 'email' => 'x@t.uz', 'role' => 'admin'])->assertStatus(422);
        $this->actingAs($this->admin)->post('/panel/users', ['name' => 'X', 'email' => 'mod@t.uz', 'role' => 'moderator'])->assertSessionHasErrors('email');
    }

    public function test_block_unblock_and_blocked_user_loses_access(): void
    {
        $this->actingAs($this->admin)->post("/panel/users/{$this->mod->id}/toggle")->assertSessionHas('ok');
        $this->assertFalse($this->mod->fresh()->active);
        $this->actingAs($this->mod->fresh())->get('/panel')->assertForbidden();
        $this->actingAs($this->admin)->post("/panel/users/{$this->mod->id}/toggle");
        $this->assertTrue($this->mod->fresh()->active);
    }

    public function test_cannot_block_delete_or_demote_self_or_last_admin(): void
    {
        $a = $this->actingAs($this->admin);
        $a->post("/panel/users/{$this->admin->id}/toggle")->assertStatus(422);
        $a->post("/panel/users/{$this->admin->id}/delete")->assertStatus(422);
        $a->post("/panel/users/{$this->admin->id}", ['name' => 'Admin', 'email' => 'admin@t.uz', 'role' => 'moderator'])->assertStatus(422);
        $this->assertTrue($this->admin->fresh()->isAdmin());
    }

    public function test_reset_password_and_two_factor_off(): void
    {
        $this->mod->update(['two_factor' => true]);
        $this->actingAs($this->admin)->post("/panel/users/{$this->mod->id}/password")->assertSessionHas('newpass');
        $this->assertFalse(Hash::check('secret-pass-1', $this->mod->fresh()->password));
        $this->actingAs($this->admin)->post("/panel/users/{$this->mod->id}/2fa-off")->assertSessionHas('ok');
        $this->assertFalse($this->mod->fresh()->two_factor);
        $this->actingAs($this->admin)->post("/panel/users/{$this->admin->id}/2fa-off")->assertStatus(422);
    }

    public function test_delete_user_unassigns_tickets_and_keeps_audit(): void
    {
        AuditLog::log('login', $this->mod);
        $t = Ticket::create(['user_id' => 1, 'leader_id' => 'rektor', 'name' => 'A', 'status' => 'new', 'phone' => '1', 'assigned_to' => $this->mod->id]);
        $this->actingAs($this->admin)->post("/panel/users/{$this->mod->id}/delete")->assertRedirect(route('panel.users'));
        $this->assertNull(User::find($this->mod->id));
        $this->assertNull($t->fresh()->assigned_to);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deleted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $this->mod->id]);
    }

    public function test_login_records_last_login(): void
    {
        $this->post('/panel/login', ['email' => 'mod@t.uz', 'password' => 'secret-pass-1'])->assertRedirect();
        $this->assertNotNull($this->mod->fresh()->last_login_at);
    }

    public function test_any_moderator_sees_bot_and_web_tickets(): void
    {
        $bot = Ticket::create(['user_id' => 4242, 'leader_id' => 'rektor_maslahatchi', 'name' => 'B', 'status' => 'new', 'phone' => '1', 'source' => 'bot']);
        $web = Ticket::create(['user_id' => 1, 'leader_id' => 'rektor', 'name' => 'W', 'status' => 'new', 'phone' => '2', 'source' => 'web', 'track_code' => 'ABC234']);
        $this->actingAs($this->mod)->get('/panel')->assertSee('<b>#'.$bot->id.'</b>', false)->assertSee('<b>#'.$web->id.'</b>', false);
        $this->get("/panel/tickets/{$bot->id}")->assertOk();
    }

    public function test_admin_can_reset_advisor_link_and_old_profile_data_is_deleted(): void
    {
        $l = \App\Models\Leader::find(\App\Models\Leader::ADVISOR);
        $l->update(['tg_id' => 4242]);
        $oldCode = $l->code;
        \App\Models\TgUser::of(4242)->update(['full_name' => 'Eski Profil', 'phone' => '+998901112233']);
        \Illuminate\Support\Facades\DB::table('bot_states')->insert(['tg_id' => 4242, 'state' => 'x']);
        \Illuminate\Support\Facades\DB::table('msg_map')->insert(['chat_id' => 4242, 'message_id' => 5, 'ticket_id' => 1]);

        $this->actingAs($this->mod)->get('/panel/advisor')->assertForbidden();
        $this->post('/panel/advisor/reset')->assertForbidden();
        $this->actingAs($this->admin)->get('/panel/advisor')->assertOk()->assertSee('Ulangan')->assertSee('start=lead_'.$oldCode, false);
        $this->post('/panel/advisor/reset')->assertRedirect(route('panel.advisor'));

        $l = $l->fresh();
        $this->assertNull($l->tg_id);
        $this->assertNotSame($oldCode, $l->code);
        $this->assertDatabaseMissing('tg_users', ['tg_id' => 4242]);
        $this->assertDatabaseMissing('bot_states', ['tg_id' => 4242]);
        $this->assertDatabaseMissing('msg_map', ['chat_id' => 4242]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'advisor.reset']);
        $this->assertStringNotContainsString('4242', (string) AuditLog::where('action', 'advisor.reset')->value('meta'));

        // eski havola endi ishlamaydi, yangisi ulaydi
        $this->hook($this->msg(777, '/start lead_'.$oldCode));
        $this->assertNull($l->fresh()->tg_id);
        $this->hook($this->msg(777, '/start lead_'.$l->code));
        $this->assertSame(777, $l->fresh()->tg_id);
    }
}
