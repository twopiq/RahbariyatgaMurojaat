<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Panel foydalanuvchilari (admin / moderator) boshqaruvi. Faqat admin. Parollar hech qachon saqlanmaydi va auditga yozilmaydi. */
class PanelUserController extends Controller
{
    private function fields(Request $r, ?User $user = null): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(['admin', 'moderator'])],
            'tg_id' => ['nullable', 'integer', 'min:1'],
        ], [], ['name' => 'F.I.Sh.', 'email' => 'Email', 'role' => 'Rol', 'tg_id' => 'Telegram ID']);
        $d['email'] = strtolower(trim($d['email']));
        $d['tg_id'] = $d['tg_id'] ?? null;
        $d['two_factor'] = $r->boolean('two_factor');
        if ($d['role'] === 'admin' && ! $d['tg_id']) {
            abort(422, 'Admin uchun Telegram ID majburiy: kirish kodi shu yerga yuboriladi.');
        }
        return $d;
    }

    /** Oxirgi faol adminni o'chirib/bloklab/pasaytirib bo'lmaydi */
    private function lastAdmin(User $u): bool
    {
        return $u->isAdmin() && $u->active && User::where('role', 'admin')->where('active', true)->count() <= 1;
    }

    private function newPassword(): string
    {
        return Str::password(12, true, true, false);
    }

    public function index(Request $r): View
    {
        $q = User::query()->orderByDesc('active')->orderBy('role')->orderBy('name');
        $f = $r->only(['q', 'role', 'st']);
        if (! empty($f['q'])) {
            $s = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($f['q'])).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('email', 'like', $s));
        }
        if (in_array($f['role'] ?? '', ['admin', 'moderator'], true)) { $q->where('role', $f['role']); }
        if (($f['st'] ?? '') === 'active') { $q->where('active', true); }
        if (($f['st'] ?? '') === 'blocked') { $q->where('active', false); }
        return view('panel.users', [
            'users' => $q->paginate(20)->withQueryString(), 'f' => $f,
            'total' => User::count(), 'admins' => User::where('role', 'admin')->count(),
            'blocked' => User::where('active', false)->count(),
        ]);
    }

    public function create(): View
    {
        return view('panel.user_form', ['u' => new User]);
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $this->fields($r);
        $pass = $this->newPassword();
        $u = new User($d + ['active' => true]);
        $u->password = $pass;
        $u->save();
        AuditLog::log('user.created', $r->user(), null, ['user' => $u->id, 'role' => $u->role]);
        return redirect()->route('panel.users.edit', $u)->with('ok', 'Foydalanuvchi yaratildi.')
            ->with('newpass', $pass);
    }

    public function edit(User $user): View
    {
        return view('panel.user_form', ['u' => $user, 'lastAdmin' => $this->lastAdmin($user)]);
    }

    public function update(Request $r, User $user): RedirectResponse
    {
        $d = $this->fields($r, $user);
        if ($d['role'] !== 'admin' && ($this->lastAdmin($user) || $user->id === $r->user()->id)) {
            abort(422, $user->id === $r->user()->id ? 'O‘z rolingizni pasaytira olmaysiz.' : 'Oxirgi adminning rolini o‘zgartirib bo‘lmaydi.');
        }
        $user->update($d);
        AuditLog::log('user.updated', $r->user(), null, ['user' => $user->id, 'role' => $user->role]);
        return redirect()->route('panel.users.edit', $user)->with('ok', 'Saqlandi.');
    }

    public function toggle(Request $r, User $user): RedirectResponse
    {
        if ($user->active && ($user->id === $r->user()->id || $this->lastAdmin($user))) {
            abort(422, $user->id === $r->user()->id ? 'O‘zingizni bloklay olmaysiz.' : 'Oxirgi faol adminni bloklab bo‘lmaydi.');
        }
        $user->active = ! $user->active;
        $user->save();
        // Bloklangan foydalanuvchining ochiq sessiyalari ham tugaydi (RoleMiddleware active ni tekshiradi)
        AuditLog::log($user->active ? 'user.unblocked' : 'user.blocked', $r->user(), null, ['user' => $user->id]);
        return back()->with('ok', $user->active ? 'Faollashtirildi.' : 'Bloklandi.');
    }

    public function resetPassword(Request $r, User $user): RedirectResponse
    {
        $pass = $this->newPassword();
        $user->password = $pass;
        $user->save();
        AuditLog::log('user.password_reset', $r->user(), null, ['user' => $user->id]);
        return redirect()->route('panel.users.edit', $user)->with('ok', 'Yangi parol yaratildi.')->with('newpass', $pass);
    }

    public function twoFactorOff(Request $r, User $user): RedirectResponse
    {
        if ($user->isAdmin()) {
            abort(422, 'Admin uchun ikki bosqichli kirish majburiy.');
        }
        $user->update(['two_factor' => false]);
        AuditLog::log('user.2fa_off', $r->user(), null, ['user' => $user->id]);
        return back()->with('ok', 'Ikki bosqichli kirish o‘chirildi.');
    }

    public function destroy(Request $r, User $user): RedirectResponse
    {
        if ($user->id === $r->user()->id) { abort(422, 'O‘zingizni o‘chira olmaysiz.'); }
        if ($this->lastAdmin($user)) { abort(422, 'Oxirgi faol adminni o‘chirib bo‘lmaydi.'); }
        DB::transaction(function () use ($user) {
            DB::table('tickets')->where('assigned_to', $user->id)->update(['assigned_to' => null]);
            $user->delete();
        });
        AuditLog::log('user.deleted', $r->user(), null, ['user' => $user->id, 'email' => $user->email]);   // audit tarixi saqlanadi
        return redirect()->route('panel.users')->with('ok', 'Foydalanuvchi o‘chirildi.');
    }
}
