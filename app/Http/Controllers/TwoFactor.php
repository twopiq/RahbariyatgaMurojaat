<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/** Panelga kirishning 2-bosqichi: parol to'g'ri bo'lgach Telegram botga 6 xonali kod yuboriladi. */
class TwoFactor extends Controller
{
    public const TTL = 300;       // kod amal qilish muddati, soniya
    public const MAX_TRIES = 5;
    public const RESEND_AFTER = 60;

    /** Parol tekshiruvidan keyin chaqiriladi (foydalanuvchi hali tizimga kirmagan). */
    public function begin(Request $r, User $u): RedirectResponse
    {
        if (! $u->tg_id) {
            AuditLog::log('2fa.no_tg', 'applicant', null, ['user' => $u->id]);
            return redirect()->route('panel.login')->withErrors(['email' => "Telegram ulanmagan: ikkinchi bosqich uchun adminga murojaat qiling (murojaat:user ... --tg=ID)."]);
        }
        $r->session()->regenerate();
        $r->session()->put('tf.uid', $u->id);
        return $this->issue($r, $u) ?? redirect()->route('panel.2fa');
    }

    public function form(Request $r): View|RedirectResponse
    {
        if (! $r->session()->has('tf.uid')) {
            return redirect()->route('panel.login');
        }
        return view('panel.twofactor', ['wait' => max(0, self::RESEND_AFTER - (time() - (int) $r->session()->get('tf.sent', 0)))]);
    }

    public function verify(Request $r): RedirectResponse
    {
        $uid = $r->session()->get('tf.uid');
        $user = $uid ? User::where('active', true)->find($uid) : null;
        if (! $user) {
            return redirect()->route('panel.login');
        }
        $r->validate(['code' => ['required', 'string']]);
        $code = preg_replace('/\D/', '', (string) $r->input('code'));
        $hash = $r->session()->get('tf.hash');
        if (! $hash || time() > (int) $r->session()->get('tf.exp', 0)) {
            return back()->withErrors(['code' => 'Kod muddati tugadi. Yangi kod so\'rang.']);
        }
        $tries = (int) $r->session()->get('tf.tries', 0) + 1;
        $r->session()->put('tf.tries', $tries);
        if (! Hash::check($code, $hash)) {
            AuditLog::log('2fa.failed', 'applicant', null, ['user' => $user->id]);
            if ($tries >= self::MAX_TRIES) {
                $this->clear($r);
                $r->session()->forget('tf.uid');
                return redirect()->route('panel.login')->withErrors(['email' => 'Juda ko\'p noto\'g\'ri kod. Qaytadan kiring.']);
            }
            return back()->withErrors(['code' => 'Kod noto\'g\'ri. Qolgan urinish: '.(self::MAX_TRIES - $tries).'.']);
        }
        $this->clear($r);
        Auth::login($user);
        $r->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::log('login', $user, null, ['2fa' => true]);
        return redirect()->intended(route('panel.index'));
    }

    public function resend(Request $r): RedirectResponse
    {
        $user = ($uid = $r->session()->get('tf.uid')) ? User::where('active', true)->find($uid) : null;
        if (! $user) {
            return redirect()->route('panel.login');
        }
        if (time() - (int) $r->session()->get('tf.sent', 0) < self::RESEND_AFTER) {
            return back()->withErrors(['code' => 'Yangi kodni biroz keyin so\'rang.']);
        }
        return $this->issue($r, $user) ?? back()->with('ok', 'Yangi kod yuborildi.');
    }

    public function cancel(Request $r): RedirectResponse
    {
        $this->clear($r);
        $r->session()->forget('tf.uid');
        return redirect()->route('panel.login');
    }

    /** Ixtiyoriy yoqish/o'chirish (moderator). Admin uchun doim majburiy. */
    public function toggle(Request $r): RedirectResponse
    {
        $u = $r->user();
        if ($u->isAdmin()) {
            return back()->with('ok', 'Admin uchun ikkinchi bosqich doim yoqilgan.');
        }
        $r->validate(['password' => ['required', 'string']]);
        if (! Hash::check($r->input('password'), $u->password)) {
            return back()->withErrors(['password' => 'Parol noto\'g\'ri.']);
        }
        if (! $u->two_factor && ! $u->tg_id) {
            return back()->withErrors(['password' => 'Telegram ulanmagan, yoqib bo\'lmaydi.']);
        }
        $u->two_factor = ! $u->two_factor;
        $u->save();
        AuditLog::log($u->two_factor ? '2fa.enabled' : '2fa.disabled', $u);
        return back()->with('ok', $u->two_factor ? 'Ikkinchi bosqich yoqildi.' : 'Ikkinchi bosqich o\'chirildi.');
    }

    public function security(Request $r): View
    {
        return view('panel.security', ['user' => $r->user()]);
    }

    /** Kod yaratib Telegramga yuboradi. Xato bo'lsa — yo'naltirish, muvaffaqiyatda null. */
    private function issue(Request $r, User $u): ?RedirectResponse
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            app(Telegram::class)->send((int) $u->tg_id, "🔐 Panelga kirish kodi: <code>{$code}</code>\nMuddati 5 daqiqa. Agar siz kirmayotgan bo'lsangiz, hech kimga bermang va adminga xabar bering.");
        } catch (\Throwable $e) {
            $this->clear($r);
            $r->session()->forget('tf.uid');
            return redirect()->route('panel.login')->withErrors(['email' => "Kodni Telegramga yuborib bo'lmadi. Botni oching va /start bosing, so'ng qayta urining."]);
        }
        $r->session()->put(['tf.hash' => Hash::make($code), 'tf.exp' => time() + self::TTL, 'tf.tries' => 0, 'tf.sent' => time()]);
        return null;
    }

    private function clear(Request $r): void
    {
        $r->session()->forget(['tf.hash', 'tf.exp', 'tf.tries', 'tf.sent']);
    }
}
