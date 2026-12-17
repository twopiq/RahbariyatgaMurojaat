<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverWebTicket;
use App\Models\Applicant;
use App\Models\Leader;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Services\Appeals;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** «Rektorga murojaat» veb-sayti: taklif / e'tiroz. Murojaat botdagi Rektor maslahatchisiga tushadi. */
class RektorSite extends Controller
{
    private const WHO = ['staff', 'student', 'parent'];
    private const KINDS = ['taklif', 'etiroz'];
    private const MIN_WORDS = 3;

    private function lang(Request $r): ?string
    {
        $l = $r->query('lang');
        if ($l && in_array($l, Site::LANGS, true)) {
            $r->session()->put('site_lang', $l);
        }
        if ($qr = $r->query('qr')) {          // QR plakat manbasi (statistika uchun)
            $r->session()->put('qr', preg_replace('/[^A-Za-z0-9_-]/', '', (string) $qr));
        }
        $cur = $r->session()->get('site_lang');
        return in_array($cur, Site::LANGS, true) ? $cur : null;
    }

    private function view(string $name, string $lang, array $data = []): View
    {
        return view("site.$name", $data + ['lang' => $lang, 't' => fn (string $k, array $v = []) => Site::t($lang, $k, $v)]);
    }

    private static function phone(string $raw): ?string
    {
        if (! preg_match('/^\+?[\d\s\-()]+$/', trim($raw))) {
            return null;
        }
        $d = preg_replace('/\D/', '', $raw);
        if (strlen($d) < 9 || strlen($d) > 15) {
            return null;
        }
        return strlen($d) > 9 ? '+'.$d : '+998'.$d;
    }

    public function index(Request $r): View
    {
        $lang = $this->lang($r);
        if (! $lang) {
            return view('site.lang', ['names' => Site::names(), 'lang' => 'uz', 't' => fn (string $k, array $v = []) => Site::t('uz', $k, $v)]);
        }
        return $this->view('form', $lang, ['minWords' => self::MIN_WORDS, 'max' => config('murojaat.max_text')]);
    }

    public function submit(Request $r): RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        if ($r->filled('website')) {        // honeypot: botlar to'ldiradi
            return redirect()->route('site.index');
        }
        $key = 'rector-site:'.$r->ip();
        $limit = (int) config('murojaat.max_per_hour');
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return back()->withInput()->withErrors(['limit' => Site::t($lang, 'err_limit')]);
        }

        $v = Validator::make($r->all(), [
            'kind' => ['required', 'in:'.implode(',', self::KINDS)],
            'who' => ['required', 'in:'.implode(',', self::WHO)],
            'text' => ['required', 'string', 'max:'.config('murojaat.max_text')],
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'phone' => ['required', 'string', 'max:32'],
            'files' => ['nullable', 'array', 'max:3'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx'],
        ]);
        $errors = [];
        foreach (array_keys($v->errors()->messages()) as $f) {
            $errors[str_starts_with($f, 'files') ? 'files' : $f] = match (true) {
                $f === 'text' => Site::t($lang, 'err_long'),
                $f === 'name' => Site::t($lang, 'err_name'),
                $f === 'phone' => Site::t($lang, 'err_phone'),
                $f === 'who' => Site::t($lang, 'err_who'),
                str_starts_with($f, 'files') => Site::t($lang, 'err_file'),
                default => Site::t($lang, 'err_who'),
            };
        }
        $text = trim((string) $r->input('text'));
        if (! isset($errors['text']) && count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)) < self::MIN_WORDS) {
            $errors['text'] = Site::t($lang, 'err_text', ['n' => self::MIN_WORDS]);
        }
        $phone = self::phone((string) $r->input('phone'));
        if (! isset($errors['phone']) && ! $phone) {
            $errors['phone'] = Site::t($lang, 'err_phone');
        }
        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        $name = trim(preg_replace('/\s+/u', ' ', (string) $r->input('name')));
        $ticket = Ticket::create(['user_id' => null, 'leader_id' => Leader::ADVISOR, 'kind' => $r->input('kind'),
            'source' => 'web', 'track_code' => $this->newCode(), 'lang' => $lang,
            'name' => $name, 'status' => $r->input('who'), 'phone' => $phone, 'username' => null,
            'applicant_id' => Applicant::touchFor($phone, $name)->id, 'source_qr' => substr((string) $r->session()->get('qr'), 0, 40) ?: null]);
        app(Appeals::class)->addMsg($ticket, 'user', null, null, false, $text);
        foreach ((array) $r->file('files') as $f) {
            $safe = Str::slug(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'fayl';
            $clean = $safe.'.'.strtolower($f->getClientOriginalExtension());
            $path = $f->storeAs('appeals/'.$ticket->id, Str::lower(Str::random(6)).'_'.$clean, 'local');
            TicketFile::create(['ticket_id' => $ticket->id, 'path' => $path, 'name' => $clean, 'size' => $f->getSize()]);
        }
        RateLimiter::hit($key, 3600);
        DeliverWebTicket::dispatch($ticket->id);

        $r->session()->put('done_code', $ticket->track_code);
        return redirect()->route('site.done', $ticket->track_code);
    }

    public function done(Request $r, string $code): View|RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        $t = Ticket::where('track_code', $code)->where('source', 'web')->first();
        if (! $t || $r->session()->get('done_code') !== $code) {
            return redirect()->route('site.index');
        }
        $bot = config('murojaat.bot_username');
        return $this->view('done', $lang, ['ticket' => $t, 'tgLink' => $bot ? "https://t.me/$bot?start=web_$code" : null]);
    }

    public function status(Request $r): View
    {
        $lang = $this->lang($r) ?? 'uz';
        if (! $r->isMethod('post')) {
            return $this->view('status', $lang, ['ticket' => null, 'error' => null]);
        }
        $key = 'rector-status:'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 15)) {
            return $this->view('status', $lang, ['ticket' => null, 'error' => Site::t($lang, 'err_limit')]);
        }
        RateLimiter::hit($key, 3600);
        $code = strtoupper(trim((string) $r->input('code')));
        $phone = self::phone((string) $r->input('phone'));
        $t = ($code !== '' && $phone) ? Ticket::where('track_code', $code)->where('source', 'web')->where('phone', $phone)->first() : null;
        if (! $t) {
            return $this->view('status', $lang, ['ticket' => null, 'error' => Site::t($lang, 'status_none'), 'code' => $code]);
        }
        $bot = config('murojaat.bot_username');
        return $this->view('status', $lang, ['ticket' => $t, 'error' => null, 'code' => $code,
            'replies' => $t->messages()->where('sender', 'leader')->whereNotNull('text')->orderBy('id')->get(),
            'first' => $t->messages()->where('sender', 'user')->orderBy('id')->first(),
            'tgLink' => ($bot && ! $t->user_id) ? "https://t.me/$bot?start=web_{$t->track_code}" : null]);
    }

    private function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $c = '';
            for ($i = 0; $i < 8; $i++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Ticket::where('track_code', $c)->exists());
        return $c;
    }
}
