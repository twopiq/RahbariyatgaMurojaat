<?php

namespace App\Services;

use App\Models\Applicant;
use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Models\TgUser;
use App\Support\I18n;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** Murojaatlar: yaratish, rahbarga / murojaatchiga yetkazish, yopish, ko'rish huquqlari. */
class Appeals
{
    public function __construct(private Telegram $tg) {}

    public static function h(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function isAdmin(int $uid): bool
    {
        return in_array($uid, config('murojaat.admin_ids'), true);
    }

    /** Foydalanuvchi qaysi rahbar(lar) sifatida ulangan */
    public static function leaderIds(int $uid): array
    {
        return Leader::where('tg_id', $uid)->pluck('id')->all();
    }

    /** Admin hammasini, rahbar faqat o'ziga yo'llanganlarni ko'radi; aks holda null */
    public static function visible(int $uid): ?Builder
    {
        if (self::isAdmin($uid)) {
            return Ticket::query();
        }
        $ids = self::leaderIds($uid);
        return $ids ? Ticket::whereIn('leader_id', $ids) : null;
    }

    public function create(TgUser $u, string $leaderId, ?string $username, ?string $kind = null): Ticket
    {
        $ap = Applicant::touchFor($u->phone, $u->full_name, $u->tg_id);
        return Ticket::create(['user_id' => $u->tg_id, 'leader_id' => $leaderId, 'kind' => $kind, 'name' => $u->full_name,
            'status' => $u->status, 'phone' => $u->phone, 'username' => $username, 'applicant_id' => $ap->id]);
    }

    public function recentCount(int $uid): int
    {
        return Ticket::where('user_id', $uid)->where('created_at', '>', now()->subHour())->count();
    }

    public function addMsg(Ticket $t, string $sender, ?int $chat, ?int $msg, bool $delivered = false, ?string $text = null, ?array $ids = null): Message
    {
        if ($sender === 'user') {
            $this->markReopened($t);
        }
        $m = Message::create(['ticket_id' => $t->id, 'sender' => $sender, 'src_chat' => $chat, 'src_msg' => $msg,
            'delivered' => $delivered, 'text' => $text, 'ids' => ($ids && count($ids) > 1) ? implode(',', $ids) : null]);
        $t->touch();
        return $m;
    }

    public function map(int $chat, int $msgId, int $ticketId): void
    {
        DB::table('msg_map')->updateOrInsert(['chat_id' => $chat, 'message_id' => $msgId], ['ticket_id' => $ticketId]);
    }

    public function mapped(int $chat, int $msgId): ?int
    {
        return DB::table('msg_map')->where('chat_id', $chat)->where('message_id', $msgId)->value('ticket_id');
    }

    public function notifyAdmins(string $text): void
    {
        foreach (config('murojaat.admin_ids') as $a) {
            $this->tg->quiet('sendMessage', ['chat_id' => $a, 'text' => $text, 'parse_mode' => 'HTML']);
        }
    }

    /** Maslahatchi tugmalari: [Qabul qilish] (faqat yangi), [Javob berish] [Yopish], [Saytda ochish] (APP_URL https bo'lsa) */
    public function leaderKb(int $tid, bool $closed = false, ?string $state = null): array
    {
        $rows = [];
        if (! $closed && $state === 'new') {
            $rows[] = [Kb::btn('✅ Qabul qilish', "AC:$tid")];
        }
        $row = [Kb::btn('↩️ Javob berish', "LR:$tid")];
        if (! $closed) {
            $row[] = Kb::btn('✅ Yopish', "LC:$tid");
        }
        $rows[] = $row;
        $url = rtrim((string) config('app.url'), '/');
        if (str_starts_with($url, 'https://') && ! str_contains($url, 'localhost')) {
            $rows[] = [['text' => '🌐 Saytda ochish', 'url' => "$url/panel/tickets/$tid"]];
        }
        return Kb::inline($rows);
    }

    /** Murojaatchi xabarini rahbarga yetkazish. false -> rahbar ulanmagan / xato. */
    public function deliverUserMsg(Message $m): bool
    {
        $t = $m->ticket;
        $ld = Leader::find($t->leader_id);
        if (! $ld || ! $ld->tg_id) {
            return false;
        }
        $tg = (int) $ld->tg_id;
        $first = Message::where('ticket_id', $t->id)->min('id') == $m->id;
        if ($first) {
            $uname = $t->username ? '@'.$t->username : '—';
            $kind = $t->kind ? ' · '.(I18n::t('uz', 'kind')[$t->kind] ?? $t->kind) : '';
            $head = "📨 <b>Yangi murojaat #{$t->id}</b>{$kind}\n🎯 ".self::h($ld->post_uz)."\n\n"
                .'👤 <b>'.self::h($t->name)."</b>\n🏷 ".(I18n::status('uz')[$t->status] ?? $t->status)."\n"
                .'📞 '.self::h($t->phone)."\n".($t->isWeb() ? '🌐 sayt orqali'.($t->user_id ? " · <a href=\"tg://user?id={$t->user_id}\">Telegram</a>" : '')
                    : "🔗 {$uname} · <a href=\"tg://user?id={$t->user_id}\">profil</a>");
        } else {
            $head = "💬 <b>#{$t->id}</b> · ".self::h($t->name).':';
        }
        $kb = $this->leaderKb($t->id, $t->closed, $t->state);
        try {
            if ($m->text) {
                $sent = [$this->tg->send($tg, $head."\n\n".self::h($m->text), $kb)];
            } elseif ($m->ids) {
                $h = $this->tg->send($tg, $head, $kb);
                $sent = [$h, ...$this->tg->copyMany($tg, (int) $m->src_chat, $m->idList())];
            } else {
                $h = $this->tg->send($tg, $head);
                $sent = [$h, $this->tg->copy($tg, (int) $m->src_chat, (int) $m->src_msg, $kb)];
            }
            if ($first && $t->isWeb()) {          // saytdan biriktirilgan fayllar
                foreach ($t->files as $f) {
                    if (! Storage::disk('local')->exists($f->path)) {
                        continue;
                    }
                    $sent[] = $this->tg->call('sendDocument', ['chat_id' => $tg, 'caption' => "📎 #{$t->id} · ".$f->name],
                        ['document' => [Storage::disk('local')->get($f->path), $f->name]]);
                }
            }
            foreach ($sent as $s) {
                $this->map($tg, $s['message_id'], $t->id);
            }
            $m->update(['delivered' => true]);
            return true;
        } catch (TelegramError $e) {
            Log::error("Rahbarga yetkazib bo'lmadi (ticket {$t->id}, {$ld->id} -> {$tg}): ".$e->getMessage());
            return false;
        }
    }

    public function flushPending(string $leaderId): array
    {
        $rows = Message::where('sender', 'user')->where('delivered', false)
            ->whereHas('ticket', fn ($q) => $q->where('leader_id', $leaderId))->orderBy('id')->get();
        $ok = 0;
        foreach ($rows as $r) {
            $ok += (int) $this->deliverUserMsg($r);
        }
        return [$ok, $rows->count()];
    }

    private function replyKb(string $lang, Ticket $t): ?array
    {
        return $t->closed ? null : Kb::inline([[Kb::btn(I18n::t($lang, 'reply_btn'), "UR:{$t->id}")]]);
    }

    /** Rahbar javobi (Telegramdan nusxa) -> murojaatchi */
    public function deliverLeaderCopy(Ticket $t, int $srcChat, array $ids, ?string $text): bool
    {
        if (! $t->user_id) {      // sayt orqali yuborgan, Telegramga ulanmagan: matnli javob saytdagi holat sahifasida ko'rinadi
            if (trim((string) $text) === '') {
                return false;
            }
            $this->addMsg($t, 'leader', $srcChat, $ids[0], false, $text, $ids);
            $this->markAnswered($t);
            return true;
        }
        $lang = TgUser::of($t->user_id)->lang ?: 'uz';
        $ld = Leader::find($t->leader_id);
        $kb = $this->replyKb($lang, $t);
        $head = I18n::t($lang, 'leader_answer', ['id' => $t->id, 'who' => self::h($ld?->short($lang))]);
        try {
            if (count($ids) > 1) {
                $sent = [$this->tg->send($t->user_id, $head, $kb), ...$this->tg->copyMany($t->user_id, $srcChat, $ids)];
            } else {
                $sent = [$this->tg->send($t->user_id, $head), $this->tg->copy($t->user_id, $srcChat, $ids[0], $kb)];
            }
            foreach ($sent as $s) {
                $this->map($t->user_id, $s['message_id'], $t->id);
            }
            $this->addMsg($t, 'leader', $srcChat, $ids[0], true, $text, $ids);
            $this->markAnswered($t);
            return true;
        } catch (TelegramError $e) {
            Log::error("Foydalanuvchiga yetkazib bo'lmadi (ticket {$t->id}): ".$e->getMessage());
            return false;
        }
    }

    /** Veb-paneldan yozilgan javob: Telegramga ulangan murojaatchiga botga yuboriladi, aks holda saytdagi holat sahifasida ko'rinadi */
    public function deliverPanelReply(Ticket $t, Message $m): bool
    {
        if (! $t->user_id) {
            return true;
        }
        $lang = TgUser::of($t->user_id)->lang ?: 'uz';
        $ld = Leader::find($t->leader_id);
        $head = I18n::t($lang, 'leader_answer', ['id' => $t->id, 'who' => self::h($ld?->short($lang))]);
        try {
            $sent = [$this->tg->send($t->user_id, $head."\n\n".self::h($m->text), $this->replyKb($lang, $t))];
            foreach (TicketFile::where('message_id', $m->id)->get() as $f) {
                if (Storage::disk('local')->exists($f->path)) {
                    $sent[] = $this->tg->call('sendDocument', ['chat_id' => $t->user_id, 'caption' => "📎 #{$t->id}"], ['document' => [Storage::disk('local')->get($f->path), $f->name]]);
                }
            }
            foreach ($sent as $s) {
                $this->map($t->user_id, $s['message_id'], $t->id);
            }
            $m->update(['delivered' => true]);
            return true;
        } catch (TelegramError $e) {
            Log::error("Panel javobi yetkazilmadi (ticket {$t->id}): ".$e->getMessage());
            return false;
        }
    }

    /** Murojaatchiga javob berildi (yopiq bo'lmasa) */
    public function markAnswered(Ticket $t): void
    {
        if ($t->state !== 'closed') {
            $t->update(['state' => 'answered', 'answered_at' => now()]);
        }
    }

    /** Murojaatchi yana yozdi: javob berilgan bo'lsa qayta "jarayonda" */
    public function markReopened(Ticket $t): void
    {
        if ($t->state === 'answered') {
            $t->update(['state' => 'in_progress']);
        }
    }

    public function close(Ticket $t): void
    {
        $t->update(['closed' => true]);
        if (! $t->user_id) {
            return;
        }
        $lang = TgUser::of($t->user_id)->lang ?: 'uz';
        try {
            $this->tg->send($t->user_id, I18n::t($lang, 'ticket_closed_user', ['id' => $t->id]));
        } catch (TelegramError $e) {
        }
    }

    public function pendingWarning(Ticket $t, Leader $ld): void
    {
        $this->notifyAdmins("⚠️ Murojaat #{$t->id} — <b>".self::h($ld->name_uz).'</b> hali botga ulanmagan (yoki botni bloklagan). /leaders');
    }

    /** Vaqtni O'zbekiston (UTC+5) bo'yicha */
    public static function local($carbon)
    {
        return $carbon->copy()->addHours(config('murojaat.tz_offset'));
    }
}
