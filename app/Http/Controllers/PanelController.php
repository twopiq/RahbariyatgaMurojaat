<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Services\Access;
use App\Services\Appeals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Veb-panel: admin va moderator (maslahatchi). Hudud cheklovidan tashqarida, faqat login bilan. */
class PanelController extends Controller
{
    public const STATE_LABEL = ['new' => 'Yangi', 'accepted' => 'Qabul qilindi', 'in_progress' => 'Jarayonda', 'answered' => 'Javob berildi', 'closed' => 'Yopilgan'];
    public const KIND_LABEL = ['taklif' => '💡 Taklif', 'etiroz' => "⚠️ E'tiroz"];

    // ---------------------------------------------------------------- kirish
    public function loginForm(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('panel.index') : view('panel.login');
    }

    public function login(Request $r): RedirectResponse
    {
        $data = $r->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'panel-login:'.strtolower($data['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Juda ko\'p urinish. '.RateLimiter::availableIn($key).' soniyadan keyin qayta urining.']);
        }
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'active' => true])) {
            RateLimiter::hit($key, 300);
            AuditLog::log('login.failed', 'applicant', null, ['email' => $data['email']]);
            return back()->withInput($r->only('email'))->withErrors(['email' => "Email yoki parol noto'g'ri."]);
        }
        RateLimiter::clear($key);
        $user = $r->user();
        if ($user->needsTwoFactor()) {
            // Parol to'g'ri, lekin ikkinchi bosqich tugamaguncha kirmaydi
            Auth::logout();
            return app(TwoFactor::class)->begin($r, $user);
        }
        $r->session()->regenerate();
        $r->user()->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::log('login', $r->user());
        return redirect()->intended(route('panel.index'));
    }

    public function logout(Request $r): RedirectResponse
    {
        AuditLog::log('logout', $r->user());
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect()->route('panel.login');
    }

    // ---------------------------------------------------------------- ro'yxat
    public function index(Request $r): View
    {
        $u = $r->user();
        $base = Access::scope($u);
        $q = (clone $base)->with('applicant')->orderByDesc('id');
        $f = $r->only(['state', 'kind', 'src', 'q', 'from', 'to']);
        if (in_array($f['state'] ?? '', Ticket::STATES, true)) { $q->where('state', $f['state']); }
        if (in_array($f['kind'] ?? '', ['taklif', 'etiroz'], true)) { $q->where('kind', $f['kind']); }
        if (in_array($f['src'] ?? '', ['web', 'bot'], true)) { $q->where('source', $f['src']); }
        if (! empty($f['q'])) {
            $s = trim($f['q']);
            $q->where(fn ($w) => $w->where('track_code', strtoupper($s))->orWhere('id', ctype_digit($s) ? (int) $s : 0));
        }
        if (! empty($f['from']) && strtotime($f['from'])) { $q->where('created_at', '>=', $f['from'].' 00:00:00'); }
        if (! empty($f['to']) && strtotime($f['to'])) { $q->where('created_at', '<=', $f['to'].' 23:59:59'); }

        $counts = (clone $base)->select('state', DB::raw('count(*) as c'))->groupBy('state')->pluck('c', 'state');
        $undelivered = Message::where('sender', 'user')->where('delivered', false)->whereIn('ticket_id', (clone $base)->select('id'))->count();
        return view('panel.index', ['tickets' => $q->paginate(20)->withQueryString(), 'f' => $f, 'counts' => $counts,
            'undelivered' => $undelivered, 'user' => $u]);
    }

    // ---------------------------------------------------------------- bitta murojaat
    private function ticketFor(Request $r, Ticket $ticket): Ticket
    {
        abort_unless(Access::inScope($r->user(), $ticket), 404);
        return $ticket;
    }

    public function show(Request $r, Ticket $ticket): View
    {
        $u = $r->user();
        $this->ticketFor($r, $ticket);
        $full = Access::canSeeContent($u, $ticket);
        if ($full) {
            AuditLog::log('ticket.view', $u, $ticket->id);
        }
        return view('panel.show', ['t' => $ticket->load('applicant', 'notes.user'), 'user' => $u, 'full' => $full,
            'messages' => $full ? $ticket->messages()->orderBy('id')->get() : collect(),
            'files' => $full ? $ticket->files()->orderBy('id')->get()->groupBy(fn ($x) => $x->message_id ?? 0) : collect(),
            'isRecipient' => Access::isRecipient($u, $ticket)]);
    }

    public function reveal(Request $r, Ticket $ticket): RedirectResponse
    {
        $this->ticketFor($r, $ticket);
        abort_unless($r->user()->isAdmin(), 403);
        $d = $r->validate(['reason' => ['required', 'string', 'min:8', 'max:300']]);
        Access::reveal($ticket);
        AuditLog::log('ticket.reveal', $r->user(), $ticket->id, ['reason' => $d['reason']]);
        return back();
    }

    public function accept(Request $r, Ticket $ticket): RedirectResponse
    {
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($r->user(), $ticket), 403);
        // "birinchi bosgan yutadi": faqat yangi murojaat qabul qilinadi
        $n = Ticket::whereKey($ticket->id)->where('state', 'new')->update(['state' => 'accepted', 'assigned_to' => $r->user()->id, 'accepted_at' => now(), 'updated_at' => now()]);
        if ($n) { AuditLog::log('ticket.accept', $r->user(), $ticket->id); }
        return back()->with('ok', $n ? 'Qabul qilindi.' : 'Bu murojaat allaqachon qabul qilingan.');
    }

    public function reply(Request $r, Ticket $ticket, Appeals $ap): RedirectResponse
    {
        $u = $r->user();
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($u, $ticket), 403);
        if ($ticket->closed) { return back()->withErrors(['text' => 'Murojaat yopilgan. Avval qayta oching.']); }
        $r->validate([
            'text' => ['required', 'string', 'min:2', 'max:'.config('murojaat.max_text')],
            'files' => ['nullable', 'array', 'max:3'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx'],
        ]);
        $m = Message::create(['ticket_id' => $ticket->id, 'sender' => 'leader', 'text' => trim($r->input('text')), 'delivered' => false]);
        foreach ((array) $r->file('files') as $f) {
            $safe = (Str::slug(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'fayl').'.'.strtolower($f->getClientOriginalExtension());
            $path = $f->storeAs('appeals/'.$ticket->id, Str::lower(Str::random(6)).'_'.$safe, 'local');
            TicketFile::create(['ticket_id' => $ticket->id, 'path' => $path, 'name' => $safe, 'size' => $f->getSize(), 'message_id' => $m->id]);
        }
        $ok = $ap->deliverPanelReply($ticket, $m);
        if (! $ticket->assigned_to) { $ticket->assigned_to = $u->id; $ticket->accepted_at = $ticket->accepted_at ?? now(); }
        $ticket->state = 'answered';
        $ticket->answered_at = now();
        $ticket->save();
        AuditLog::log('ticket.reply', $u, $ticket->id, ['files' => count((array) $r->file('files'))]);
        return back()->with('ok', $ok ? ($ticket->user_id ? 'Javob botga yuborildi.' : 'Javob saqlandi: murojaatchi uni saytdagi holat sahifasida ko\'radi.') : 'Javob saqlandi, lekin Telegramga yetkazib bo\'lmadi.');
    }

    public function note(Request $r, Ticket $ticket): RedirectResponse
    {
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($r->user(), $ticket), 403);
        $d = $r->validate(['body' => ['required', 'string', 'max:2000']]);
        $ticket->notes()->create(['user_id' => $r->user()->id, 'body' => trim($d['body'])]);
        AuditLog::log('ticket.note', $r->user(), $ticket->id);
        return back()->with('ok', 'Izoh saqlandi.');
    }

    public function close(Request $r, Ticket $ticket, Appeals $ap): RedirectResponse
    {
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($r->user(), $ticket), 403);
        $ap->close($ticket);
        AuditLog::log('ticket.close', $r->user(), $ticket->id);
        return back()->with('ok', 'Murojaat yopildi.');
    }

    public function reopen(Request $r, Ticket $ticket): RedirectResponse
    {
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($r->user(), $ticket), 403);
        $ticket->update(['state' => $ticket->answered_at ? 'in_progress' : 'accepted']);
        AuditLog::log('ticket.reopen', $r->user(), $ticket->id);
        return back()->with('ok', 'Murojaat qayta ochildi.');
    }

    public function file(Request $r, TicketFile $file): StreamedResponse
    {
        $ticket = Ticket::findOrFail($file->ticket_id);
        $this->ticketFor($r, $ticket);
        abort_unless(Access::canSeeContent($r->user(), $ticket) && Storage::disk('local')->exists($file->path), 403);
        AuditLog::log('file.download', $r->user(), $ticket->id, ['file' => $file->id]);
        return Storage::disk('local')->download($file->path, $file->name);
    }
}
