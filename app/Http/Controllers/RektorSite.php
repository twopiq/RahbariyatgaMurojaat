<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverWebTicket;
use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\Leader;
use App\Models\Message;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Services\Appeals;
use App\Services\Telegram;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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
        $surveys = Survey::where('active', true)->with('questions')->orderBy('id')->get()->keyBy('audience');
        return $this->view('form', $lang, ['minWords' => self::MIN_WORDS, 'max' => config('murojaat.max_text'), 'surveys' => $surveys,
            'openSurvey' => session('open_survey')]);
    }

    /** So'rovnoma javoblari: har savolga kamida bitta variant; «Boshqa» tanlansa matn shart. Anonim bo'lmasa F.I.Sh. + telefon majburiy. */
    public function survey(Request $r, Survey $survey): RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        $back = fn (string $msg) => redirect()->route('site.index')->with('open_survey', $survey->audience)->withErrors(['survey' => $msg])->withInput();
        if (! $survey->active) {
            abort(404);
        }
        if ($r->filled('website')) {
            return redirect()->route('site.index');
        }
        $key = 'survey-site:'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $back(Site::t($lang, 'err_limit'));
        }

        $answers = [];
        foreach ($survey->questions as $q) {
            $n = count($q->options);
            $raw = $r->input("a.{$q->id}");
            $vals = array_values(array_unique(array_map('strval', is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw]))));
            $opts = [];
            $other = false;
            foreach ($vals as $v) {
                if ($v === 'other' && $q->other) {
                    $other = true;
                } elseif (ctype_digit($v) && (int) $v < $n) {
                    $opts[] = (int) $v;
                }
            }
            if ($q->type === 'single' && count($opts) + (int) $other > 1) {
                return $back(Site::t($lang, 'err_survey_q'));
            }
            if (! $opts && ! $other) {
                return $back(Site::t($lang, 'err_survey_q'));
            }
            $otherText = trim(mb_substr((string) $r->input("o.{$q->id}"), 0, 500));
            if ($other && mb_strlen($otherText) < 2) {
                return $back(Site::t($lang, 'err_survey_other'));
            }
            sort($opts);
            $answers[$q->id] = ['opts' => $opts] + ($other ? ['other' => $otherText] : []);
        }

        $name = $phone = null;
        if (! $survey->anonymous) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $r->input('name')));
            $phone = self::phone((string) $r->input('phone'));
            if (mb_strlen($name) < 3 || mb_strlen($name) > 80) {
                return $back(Site::t($lang, 'err_name'));
            }
            if (! $phone) {
                return $back(Site::t($lang, 'err_phone'));
            }
            if (SurveyResponse::where('survey_id', $survey->id)->where('phone', $phone)->exists()) {
                return $back(Site::t($lang, 'err_survey_dup'));
            }
        } elseif ($r->session()->get("survey_done.{$survey->id}")) {
            return $back(Site::t($lang, 'err_survey_dup'));
        }

        SurveyResponse::create(['survey_id' => $survey->id, 'name' => $name, 'phone' => $phone,
            'applicant_id' => $phone ? Applicant::touchFor($phone, $name)->id : null, 'answers' => $answers, 'lang' => $lang,
            'source_qr' => substr((string) $r->session()->get('qr'), 0, 40) ?: null]);
        RateLimiter::hit($key, 3600);
        $r->session()->put("survey_done.{$survey->id}", true);
        return redirect()->route('site.survey.done');
    }

    public function surveyDone(Request $r): View
    {
        $lang = $this->lang($r) ?? 'uz';
        return $this->view('survey_done', $lang);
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

    public function status(Request $r): View|RedirectResponse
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
        $r->session()->put("status_ok.{$t->track_code}", time() + 1800);      // kod + telefon to'g'ri: 30 daqiqa kirish
        return redirect()->route('site.status.show', $t->track_code);
    }

    private function granted(Request $r, string $code): ?Ticket
    {
        $code = strtoupper($code);
        if ((int) $r->session()->get("status_ok.$code", 0) < time()) {
            return null;
        }
        return Ticket::where('track_code', $code)->where('source', 'web')->first();
    }

    public function statusShow(Request $r, string $code): View|RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        $t = $this->granted($r, $code);
        if (! $t) {
            return redirect()->route('site.status');
        }
        $bot = config('murojaat.bot_username');
        $thread = $t->messages()->whereNotNull('text')->orderBy('id')->get();
        $files = $t->files()->whereNotNull('message_id')->get()->groupBy('message_id')
            ->map(fn ($g) => $g->map(fn ($f) => ['name' => $f->name, 'url' => URL::temporarySignedRoute('site.file', now()->addMinutes(30), ['file' => $f->id])]));
        return $this->view('status', $lang, ['ticket' => $t, 'error' => null, 'code' => $t->track_code, 'thread' => $thread, 'files' => $files,
            'tgLink' => ($bot && ! $t->user_id) ? "https://t.me/$bot?start=web_{$t->track_code}" : null]);
    }

    /** Murojaatchi izoh / savol yozadi: maslahatchiga botda yetkaziladi */
    public function comment(Request $r, string $code, Appeals $ap): RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        $t = $this->granted($r, $code);
        if (! $t) {
            return redirect()->route('site.status');
        }
        $key = 'rector-comment:'.$r->ip();
        if ($t->closed || RateLimiter::tooManyAttempts($key, 20)) {
            return back()->withErrors(['comment' => Site::t($lang, $t->closed ? 'closed_note' : 'err_limit')]);
        }
        $text = trim((string) $r->input('comment'));
        if (mb_strlen($text) < 2 || mb_strlen($text) > (int) config('murojaat.max_text')) {
            return back()->withErrors(['comment' => Site::t($lang, 'err_long')]);
        }
        RateLimiter::hit($key, 3600);
        $ap->addMsg($t, 'user', null, null, false, $text);
        DeliverWebTicket::dispatch($t->id);
        return back()->with('sent', Site::t($lang, 'comment_sent'));
    }

    /** Telegram hisobi almashgan murojaatchi: eski ulanishni uzib, yangisini ulash imkonini beradi (kod + telefon bilan kirgan bo'lsagina) */
    public function relink(Request $r, string $code, Telegram $tg): RedirectResponse
    {
        $lang = $this->lang($r) ?? 'uz';
        $t = $this->granted($r, $code);
        if (! $t) {
            return redirect()->route('site.status');
        }
        $key = 'rector-relink:'.$t->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['relink' => Site::t($lang, 'err_limit')]);
        }
        RateLimiter::hit($key, 3600);
        if ($t->user_id) {
            $old = (int) $t->user_id;
            $t->update(['user_id' => null]);
            AuditLog::log('ticket.relink', null, $t->id, ['old_tg' => $old]);
            try { $tg->send($old, "ℹ️ #{$t->id}: murojaat boshqa Telegram hisobiga o‘tkazish uchun uzildi."); } catch (\Throwable) {}
        }
        return back()->with('sent', Site::t($lang, 'relink_done'));
    }

    /** Moderator javobiga biriktirilgan fayl (imzolangan, vaqtinchalik havola) */
    public function file(Request $r, TicketFile $file)
    {
        $m = $file->message_id ? Message::find($file->message_id) : null;
        abort_unless($m && $m->sender === 'leader' && Storage::disk('local')->exists($file->path), 404);
        return Storage::disk('local')->download($file->path, $file->name);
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
