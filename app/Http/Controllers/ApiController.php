<?php

namespace App\Http\Controllers;

use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use App\Services\Appeals;
use App\Services\EditError;
use App\Services\LeaderAdmin;
use App\Support\I18n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Mini App uchun JSON API (autentifikatsiya: TelegramAuth middleware). */
class ApiController extends Controller
{
    private const STATUSES = ['student', 'teacher', 'staff', 'applicant', 'parent', 'other'];

    public function __construct(private Appeals $ap, private LeaderAdmin $la) {}

    private function err(string $code, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $code], $status);
    }

    private function uid(Request $r): int { return $r->attributes->get('uid'); }

    private function lang(int $uid): string { return TgUser::of($uid)->lang ?: 'uz'; }

    private function utc($c): string { return $c->copy()->utc()->format('Y-m-d H:i:s'); }

    private function leaderJson(Leader $l, string $lang): array
    {
        return ['id' => $l->id, 'name' => $l->name($lang), 'post' => $l->post($lang), 'group' => $l->group,
            'photo' => '/cards/'.$l->card];
    }

    /** 'user' | 'leader' | 'admin' | null */
    private function role(int $uid, Ticket $t): ?string
    {
        if ($t->user_id === $uid) return 'user';
        if (in_array($t->leader_id, Appeals::leaderIds($uid), true)) return 'leader';
        if (Appeals::isAdmin($uid)) return 'admin';
        return null;
    }

    private function ticketRow(Ticket $t, string $lang): array
    {
        $last = Message::where('ticket_id', $t->id)->orderByDesc('id')->first();
        $ld = Leader::find($t->leader_id);
        return ['id' => $t->id, 'closed' => $t->closed, 'created' => $this->utc($t->created_at),
            'leader' => $ld ? $ld->post($lang) : $t->leader_id, 'leader_name' => $ld ? $ld->name($lang) : '',
            'leader_id' => $t->leader_id, 'name' => $t->name,
            'last' => $last ? ($last->text ?: '📎') : '', 'last_from' => $last?->sender,
            'last_at' => $this->utc($last ? $last->created_at : $t->created_at)];
    }

    public function bootstrap(Request $r): JsonResponse
    {
        $uid = $this->uid($r);
        $u = TgUser::of($uid);
        $tg = $r->attributes->get('tg_user');
        $lang = $u->lang ?: substr($tg['language_code'] ?? 'uz', 0, 2);
        if (! isset(I18n::langs()[$lang])) $lang = 'uz';
        $st = I18n::status($lang);
        return response()->json([
            'me' => ['id' => $uid, 'lang' => $lang, 'has_lang' => (bool) $u->lang, 'full_name' => $u->full_name ?: '',
                'status' => $u->status ?: '', 'phone' => $u->phone ?: '', 'banned' => $u->banned,
                'tg_name' => trim(($tg['first_name'] ?? '').' '.($tg['last_name'] ?? ''))],
            'roles' => ['admin' => Appeals::isAdmin($uid), 'leaders' => Appeals::leaderIds($uid)],
            'statuses' => array_intersect_key($st, array_flip(self::STATUSES)),
            'leaders' => Leader::ordered()->map(fn ($l) => $this->leaderJson($l, $lang))->values(),
        ]);
    }

    public function profile(Request $r): JsonResponse
    {
        $uid = $this->uid($r);
        $d = $r->json()->all();
        $kw = [];
        if (array_key_exists('lang', $d)) {
            if (! isset(I18n::langs()[$d['lang']])) return $this->err('lang');
            $kw['lang'] = $d['lang'];
        }
        if (array_key_exists('full_name', $d)) {
            $n = trim(preg_replace('/\s+/u', ' ', (string) $d['full_name']));
            if (mb_strlen($n) < 3 || mb_strlen($n) > 100) return $this->err('name');
            $kw['full_name'] = $n;
        }
        if (array_key_exists('status', $d)) {
            if (! in_array($d['status'], self::STATUSES, true)) return $this->err('status');
            $kw['status'] = $d['status'];
        }
        if (array_key_exists('phone', $d)) {
            $p = trim((string) $d['phone']);
            if (! preg_match('/^\+?\d[\d\s\-()]{8,16}$/', $p)) return $this->err('phone');
            $kw['phone'] = '+'.preg_replace('/\D/', '', $p);
        }
        if ($kw) TgUser::of($uid)->update($kw);
        return response()->json(['ok' => true]);
    }

    public function tickets(Request $r): JsonResponse
    {
        $uid = $this->uid($r);
        $box = $r->query('box', 'mine');
        $lang = $this->lang($uid);
        if ($box === 'mine') {
            $rows = Ticket::where('user_id', $uid)->orderByDesc('id')->limit(100)->get();
        } elseif (Appeals::isAdmin($uid) && $box === 'all') {
            $rows = Ticket::orderByDesc('id')->limit(200)->get();
        } elseif ($ids = Appeals::leaderIds($uid)) {
            $rows = Ticket::whereIn('leader_id', $ids)->orderByDesc('id')->limit(200)->get();
        } else {
            $rows = collect();
        }
        $out = $rows->map(fn ($t) => $this->ticketRow($t, $lang))->sortByDesc('last_at')->values();
        return response()->json(['tickets' => $out]);
    }

    public function create(Request $r): JsonResponse
    {
        $uid = $this->uid($r);
        $d = $r->json()->all();
        $u = TgUser::of($uid);
        if ($u->banned) return $this->err('banned', 403);
        $ld = Leader::find($d['leader'] ?? '');
        $text = trim((string) ($d['text'] ?? ''));
        if (! $ld || $text === '') return $this->err('empty');
        if (mb_strlen($text) > config('murojaat.max_text')) return $this->err('too_long');
        if (! $u->complete()) return $this->err('profile');
        if ($this->ap->recentCount($uid) >= config('murojaat.max_per_hour')) return $this->err('ratelimit', 429);
        $t = $this->ap->create($u, $ld->id, $r->attributes->get('tg_user')['username'] ?? null);
        $m = $this->ap->addMsg($t, 'user', null, null, false, $text);
        $ok = $this->ap->deliverUserMsg($m);
        if (! $ok) $this->ap->pendingWarning($t, $ld);
        return response()->json(['id' => $t->id, 'delivered' => $ok]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        $uid = $this->uid($r);
        $t = Ticket::find($id);
        $role = $t ? $this->role($uid, $t) : null;
        if (! $role) return $this->err('forbidden', 403);
        $after = (int) $r->query('after', 0);
        $rows = Message::where('ticket_id', $t->id)->where('id', '>', $after)->orderBy('id')->get();
        $lang = $this->lang($uid);
        $ld = Leader::find($t->leader_id);
        $head = ['id' => $t->id, 'closed' => $t->closed, 'created' => $this->utc($t->created_at), 'role' => $role,
            'leader' => $ld?->post($lang) ?? '', 'leader_name' => $ld?->name($lang) ?? '',
            'leader_photo' => $ld ? '/cards/'.$ld->card : null, 'leader_id' => $t->leader_id];
        $head['appellant'] = ($role !== 'user' || $t->user_id === $uid) ? [
            'name' => $t->name, 'status' => I18n::status($lang)[$t->status] ?? '', 'phone' => $t->phone, 'username' => $t->username] : null;
        $head['can_write'] = in_array($role, ['user', 'leader'], true) && ! $t->closed;
        $head['also_leader'] = $t->user_id === $uid && in_array($t->leader_id, Appeals::leaderIds($uid), true);
        return response()->json(['ticket' => $head, 'messages' => $rows->map(fn ($m) => [
            'id' => $m->id, 'from' => $m->sender, 'text' => $m->text, 'media' => ! $m->text, 'created' => $this->utc($m->created_at)])->values()]);
    }

    public function send(Request $r, int $id): JsonResponse
    {
        $uid = $this->uid($r);
        $t = Ticket::find($id);
        $role = $t ? $this->role($uid, $t) : null;
        $d = $r->json()->all();
        $text = trim((string) ($d['text'] ?? ''));
        if (! in_array($role, ['user', 'leader'], true)) return $this->err('forbidden', 403);
        if ($text === '') return $this->err('empty');
        if (mb_strlen($text) > config('murojaat.max_text')) return $this->err('too_long');
        if ($t->closed) return $this->err('closed', 409);
        $as = $d['as'] ?? null;
        if ($as === 'user' && $t->user_id === $uid) $role = 'user';
        elseif ($as === 'leader' && in_array($t->leader_id, Appeals::leaderIds($uid), true)) $role = 'leader';
        if ($role === 'user') {
            $ok = $this->ap->deliverUserMsg($this->ap->addMsg($t, 'user', null, null, false, $text));
        } else {
            $ok = $this->ap->deliverLeaderText($t, $text);
        }
        return response()->json(['ok' => true, 'delivered' => $ok]);
    }

    public function close(Request $r, int $id): JsonResponse
    {
        $t = Ticket::find($id);
        if (! $t || ! in_array($t->leader_id, Appeals::leaderIds($this->uid($r)), true)) return $this->err('forbidden', 403);
        $this->ap->close($t);
        return response()->json(['ok' => true]);
    }

    /** Server-Sent Events: murojaatda o'zgarish bo'lsa 'msg' hodisasi. Ulanish qisqa muddat ochiq turadi, brauzer o'zi qayta ulanadi. */
    public function stream(Request $r, int $id): JsonResponse|StreamedResponse
    {
        $t = Ticket::find($id);
        if (! $t || ! $this->role($this->uid($r), $t)) return $this->err('forbidden', 403);
        $secs = (int) config('murojaat.sse_seconds');
        $sig = fn () => DB::table('messages')->where('ticket_id', $id)->max('id').'|'.(int) DB::table('tickets')->where('id', $id)->value('closed');
        return response()->stream(function () use ($sig, $secs) {
            @set_time_limit($secs + 15);
            echo "retry: 2000\n\nevent: hello\ndata: 1\n\n";
            @ob_flush(); flush();
            $last = $sig();
            $end = microtime(true) + $secs;
            $n = 0;
            while (microtime(true) < $end && ! connection_aborted()) {
                usleep(700000);
                $cur = $sig();
                if ($cur !== $last) {
                    $last = $cur;
                    echo "event: msg\ndata: 1\n\n";
                } elseif (++$n % 20 === 0) {
                    echo ": ping\n\n";
                }
                @ob_flush(); flush();
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    /** Yil -> oy -> kun -> murojaatlar. Admin hammasini, rahbar o'zinikini ko'radi. */
    public function archive(Request $r): JsonResponse
    {
        $uid = $this->uid($r);
        $q = Appeals::visible($uid);
        if (! $q) return $this->err('forbidden', 403);
        [$y, $m, $d] = [$r->query('y'), $r->query('m'), $r->query('d')];
        $all = $q->orderByDesc('id')->get()->map(fn ($t) => [$t, Appeals::local($t->created_at)]);
        $group = fn ($rows, $fmt) => $rows->groupBy(fn ($x) => $x[1]->format($fmt))->sortKeysDesc()
            ->map(fn ($g, $k) => ['k' => (string) $k, 'n' => count($g)])->values();
        if (! $y) return response()->json(['level' => 'years', 'items' => $group($all, 'Y')]);
        $inY = $all->filter(fn ($x) => $x[1]->format('Y') === (string) $y);
        if (! $m) return response()->json(['level' => 'months', 'items' => $group($inY, 'm')]);
        $inM = $inY->filter(fn ($x) => $x[1]->format('m') === sprintf('%02d', (int) $m));
        if (! $d) return response()->json(['level' => 'days', 'items' => $group($inM, 'd')]);
        $lang = $this->lang($uid);
        $inD = $inM->filter(fn ($x) => $x[1]->format('d') === sprintf('%02d', (int) $d));
        return response()->json(['level' => 'tickets', 'tickets' => $inD->map(fn ($x) => $this->ticketRow($x[0], $lang))->values()]);
    }

    // ---------------------------------------------------------- admin: rahbarni tahrirlash
    private function admin(Request $r): ?JsonResponse
    {
        return Appeals::isAdmin($this->uid($r)) ? null : $this->err('forbidden', 403);
    }

    public function leaderGet(Request $r, string $id): JsonResponse
    {
        if ($e = $this->admin($r)) return $e;
        $l = Leader::find($id);
        if (! $l) return $this->err('leader', 404);
        return response()->json(['id' => $l->id,
            'name' => ['uz' => $l->name_uz, 'ru' => $l->name_ru, 'en' => $l->name_en],
            'post' => ['uz' => $l->post_uz, 'ru' => $l->post_ru, 'en' => $l->post_en], 'photo' => '/cards/'.$l->card]);
    }

    public function leaderPut(Request $r, string $id): JsonResponse
    {
        if ($e = $this->admin($r)) return $e;
        $d = $r->json()->all();
        try {
            $this->la->updateTexts($id, $d['name'] ?? null, $d['post'] ?? null);
        } catch (EditError $e) {
            return $this->err('bad_'.$e->getMessage());
        }
        return response()->json(['ok' => true]);
    }

    public function leaderPhoto(Request $r, string $id): JsonResponse
    {
        if ($e = $this->admin($r)) return $e;
        try {
            $name = $this->la->setPhoto($id, $r->getContent());
        } catch (EditError $e) {
            return $this->err('bad_'.$e->getMessage());
        }
        return response()->json(['ok' => true, 'photo' => '/cards/'.$name]);
    }
}
