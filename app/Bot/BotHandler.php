<?php

namespace App\Bot;

use App\Jobs\ForwardToSite;
use App\Jobs\ProcessAlbum;
use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TgUser;
use App\Services\Appeals;
use App\Services\EditError;
use App\Services\Kb;
use App\Services\LeaderAdmin;
use App\Services\Telegram;
use App\Services\TelegramError;
use App\Support\I18n;
use App\Support\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Telegram bot mantiqi (webhook update -> javob). Holat (FSM) bot_states jadvalida saqlanadi. */
class BotHandler
{
    private const CONTENT = ['text', 'photo', 'document', 'video', 'voice', 'audio', 'video_note'];
    private const MONTHS = ['', 'Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun', 'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr'];
    private const HELP_EDIT = "✏️ <b>Rahbar ma'lumotlarini o'zgartirish</b>\n<code>/setname rektor uz Familiya Ism Sharif</code>\n<code>/setpost rektor uz Lavozim matni</code>\nTillar: uz / ru / en. Rasm: rasmni <b>«Fayl»</b> sifatida (siqilmasin) yuborib, izohiga <code>/setphoto rektor</code> yozing.\nRahbar id'lari: /leaders";

    public function __construct(private Telegram $tg, private Appeals $ap, private LeaderAdmin $la) {}

    private static function h(?string $s): string { return Appeals::h($s); }

    // ------------------------------------------------------------ kirish nuqtasi
    public function handle(array $u): void
    {
        if (isset($u['callback_query'])) {
            $this->callback($u['callback_query']);
        } elseif (isset($u['message'])) {
            $this->message($u['message']);
        }
    }

    // ------------------------------------------------------------ holat (FSM)
    private function st(int $uid): array
    {
        $r = DB::table('bot_states')->where('tg_id', $uid)->first();
        return $r ? [$r->state, json_decode($r->data ?: '{}', true) ?: []] : [null, []];
    }

    private function setSt(int $uid, ?string $state, array $merge = []): void
    {
        [, $d] = $this->st($uid);
        DB::table('bot_states')->updateOrInsert(['tg_id' => $uid],
            ['state' => $state, 'data' => json_encode(array_merge($d, $merge), JSON_UNESCAPED_UNICODE)]);
    }

    private function clr(int $uid): void
    {
        DB::table('bot_states')->where('tg_id', $uid)->delete();
    }

    private function lang(int $uid): string { return TgUser::of($uid)->lang ?: 'uz'; }

    // ------------------------------------------------------------ chatni toza saqlash
    // Faqat BOTNING vaqtinchalik «ekran» xabarlari (menyu, tanlov, savollar) yangisi chiqqanda o'chadi.
    // O'chmaydi: foydalanuvchining o'z xabarlari (/start, forma javoblari, murojaat matni), «yuborildi» tasdig'i,
    // rahbar javoblari va xabarlar. Yangi xabar AVVAL yuboriladi, eskisi keyin o'chadi, chat hech qachon bo'sh qolmaydi.
    private function track(int $chat, int $id): void { DB::table('eph_messages')->insert(['chat_id' => $chat, 'message_id' => $id]); }

    /** Vaqtinchalik ekran xabarlari ro'yxatini olib, jadvaldan tozalaydi (o'chirishni chaqiruvchi o'zi qiladi). */
    private function takeEph(int $chat): array
    {
        $ids = DB::table('eph_messages')->where('chat_id', $chat)->pluck('message_id')->all();
        DB::table('eph_messages')->where('chat_id', $chat)->delete();
        return config('murojaat.clean_chat') ? $ids : [];
    }

    private function dropMessages(int $chat, array $ids): void
    {
        foreach ($ids as $id) {
            $this->tg->delete($chat, (int) $id);
        }
    }

    private function wipe(int $chat): void
    {
        $this->dropMessages($chat, $this->takeEph($chat));
    }

    /** Yangi "ekran": yangisini yuboradi va belgilaydi, so'ng oldingi ekranlarni o'chiradi. */
    private function scr(int $chat, string $text, ?array $kb = null): array
    {
        $old = $this->takeEph($chat);
        $m = $this->tg->send($chat, $text, $kb);
        $this->track($chat, $m['message_id']);
        $this->dropMessages($chat, $old);
        return $m;
    }

    /** Doimiy xabar: o'zi qoladi, oldingi ekranlar o'chadi. */
    private function done(int $chat, string $text, ?array $kb = null): array
    {
        $old = $this->takeEph($chat);
        $m = $this->tg->send($chat, $text, $kb);
        $this->dropMessages($chat, $old);
        return $m;
    }

    // ------------------------------------------------------------ klaviaturalar / matnlar
    private function menuKb(string $lang): array
    {
        $b = fn ($k) => ['text' => I18n::t($lang, $k)];
        $rows = [[$b('m_rector')], [$b('m_new')], [$b('m_my'), $b('m_profile')], [$b('m_lang'), $b('m_about')]];
        return ['keyboard' => $rows, 'resize_keyboard' => true];
    }

    private function leadersText(string $lang, string $head, $items = null): string
    {
        $lines = [];
        foreach (($items ?? Leader::ordered()) as $n => $l) {
            $lines[] = ($n + 1).'. <b>'.self::h($l->post($lang))."</b>\n    ".self::h($l->name($lang));
        }
        return $head."\n\n".implode("\n\n", $lines);
    }

    private function leadersKb($items = null): array
    {
        $btns = [];
        foreach (($items ?? Leader::ordered()) as $n => $l) {
            $btns[] = Kb::btn((string) ($n + 1), "L:{$l->id}");
        }
        return Kb::inline(array_chunk($btns, 5));
    }

    private function cancelKb(string $lang): array { return Kb::inline([[Kb::btn(I18n::t($lang, 'cancel'), 'cancel')]]); }

    private function langKb(): array
    {
        $rows = [];
        foreach (I18n::langs() as $k => $v) {
            $rows[] = [Kb::btn($v, "lang:$k")];
        }
        return Kb::inline($rows);
    }

    private function sendCard(int $chat, Leader $l, string $lang, array $kb): void
    {
        $caption = '<b>'.self::h($l->name($lang))."</b>\n".self::h($l->post($lang));
        $old = $this->takeEph($chat);
        $key = 'card_fid:'.$l->card;
        $p = ['chat_id' => $chat, 'caption' => $caption, 'parse_mode' => 'HTML', 'reply_markup' => $kb];
        $fid = Cache::get($key);
        if ($fid) {
            $m = $this->tg->call('sendPhoto', $p + ['photo' => $fid]);
        } else {
            $path = Leader::cardPath($l->card);
            if (! $path) {
                $m = $this->tg->send($chat, $caption, $kb);
            } else {
                $m = $this->tg->call('sendPhoto', $p, ['photo' => [file_get_contents($path), basename($path)]]);
                if (! empty($m['photo'])) {
                    Cache::forever($key, end($m['photo'])['file_id']);
                }
            }
        }
        $this->track($chat, $m['message_id']);
        $this->dropMessages($chat, $old);
    }

    // ------------------------------------------------------------ xabarlar
    private function message(array $m): void
    {
        if (($m['chat']['type'] ?? '') !== 'private' || empty($m['from'])) {
            return;
        }
        $uid = (int) $m['from']['id'];
        $chat = (int) $m['chat']['id'];
        $text = $m['text'] ?? null;
        $user = TgUser::of($uid);
        $lang = $user->lang ?: 'uz';
        $isAdmin = Appeals::isAdmin($uid);
        [$state, $data] = $this->st($uid);

        if ($isAdmin && ! empty($m['caption']) && str_starts_with($m['caption'], '/setphoto') && (isset($m['photo']) || isset($m['document']))) {
            $this->aSetPhoto($chat, $m);
            return;
        }
        if ($text !== null && str_starts_with($text, '/') && $this->command($m, $text, $user, $isAdmin)) {
            return;
        }

        if ($text !== null) {      // asosiy menyu tugmalari holatni bekor qiladi
            if (in_array($text, I18n::variants('m_lang'), true)) {
                $this->clr($uid);
                $this->scr($chat, I18n::t('uz', 'choose_lang'), $this->langKb());
                return;
            }
            if (in_array($text, I18n::variants('m_about'), true)) {
                $this->clr($uid);
                $this->scr($chat, I18n::t($lang, 'about'));
                return;
            }
            if (in_array($text, I18n::variants('m_rector'), true)) {
                $this->clr($uid);
                $this->rectorPick($chat, $user, $lang);
                return;
            }
            if (in_array($text, I18n::variants('m_new'), true)) {
                $this->clr($uid);
                $this->pick($chat, $user, $lang);
                return;
            }
        }

        // Holatga bog'liq kiritishlar
        $hasContent = collect(self::CONTENT)->contains(fn ($k) => isset($m[$k]));
        switch ($state) {
            case 'form.name':
                if ($text !== null) { $this->fName($m, $user, $lang); return; }
                break;
            case 'form.phone':
                if (isset($m['contact']) || $text !== null) { $this->fPhone($m, $user, $lang, $data); return; }
                break;
            case 'form.text':
            case 'reply.user':
            case 'reply.leader':
                if ($hasContent) { $this->contentGate($m); return; }
                break;
            case 'form.confirm':
                if ($hasContent) {          // albomning kech kelgan rasmi — murojaatga qo'shiladi
                    if (! empty($m['media_group_id']) && $m['media_group_id'] === ($data['src_gid'] ?? null)) {
                        $ids = array_unique([...($data['src_ids'] ?? []), $m['message_id']]);
                        sort($ids);
                        $this->setSt($uid, 'form.confirm', ['src_ids' => $ids]);
                    }
                    return;
                }
                break;
        }

        if ($text !== null && in_array($text, I18n::variants('m_my'), true)) {
            $this->clr($uid);
            $this->myAppeals($chat, $uid, $lang);
            return;
        }
        if ($text !== null && in_array($text, I18n::variants('m_profile'), true)) {
            $this->clr($uid);
            $this->showProfile($chat, $uid, $lang);
            return;
        }

        if (isset($m['reply_to_message']) && $hasContent) {
            if ($state) {
                $this->fallback($m, $lang, $state);
                return;
            }
            $tid = $this->ap->mapped($chat, $m['reply_to_message']['message_id']);
            $tk = $tid ? Ticket::find($tid) : null;
            if ($tk) {
                if ($tk->user_id === $uid) { $this->userToLeader($m, $tk, [$m['message_id']]); return; }
                if (in_array($tk->leader_id, Appeals::leaderIds($uid), true)) { $this->leaderToUser($m, $tk, [$m['message_id']]); return; }
            }
        }
        $this->fallback($m, $lang, $state);
    }

    /** Buyruq bo'lsa true qaytaradi (qayta ishlandi) */
    private function command(array $m, string $text, TgUser $user, bool $isAdmin): bool
    {
        $uid = $user->tg_id;
        $chat = (int) $m['chat']['id'];
        $lang = $user->lang ?: 'uz';
        $parts = preg_split('/\s+/', trim($text), 2);
        $cmd = strtolower(explode('@', ltrim($parts[0], '/'))[0]);
        $args = trim($parts[1] ?? '');

        switch ($cmd) {
            case 'start':
                if (str_starts_with($args, 'lead_')) { $this->leadStart($chat, $uid, substr($args, 5)); return true; }
                if (str_starts_with($args, 'web_')) { $this->webLink($chat, $user, substr($args, 4)); return true; }
                $this->clr($uid);
                if (! $user->lang) { $this->scr($chat, I18n::t('uz', 'choose_lang'), $this->langKb()); }
                else { $this->scr($chat, I18n::t($lang, 'welcome'), $this->menuKb($lang)); }
                return true;
            case 'cancel':
                $this->clr($uid);
                $this->scr($chat, I18n::t($lang, 'cancelled'), $this->menuKb($lang));
                return true;
            case 'murojaatlar':
                $this->clr($uid);
                $this->archYears($chat, $uid);
                return true;
        }
        if (! $isAdmin) {
            return false;
        }
        switch ($cmd) {
            case 'leaders': $this->aLeaders($chat); return true;
            case 'setname': $this->aEditTexts($chat, $args, 'name'); return true;
            case 'setpost': $this->aEditTexts($chat, $args, 'post'); return true;
            case 'editleader': $this->tg->send($chat, self::HELP_EDIT); return true;
            case 'bind':
                $p = preg_split('/\s+/', $args);
                if (count($p) !== 2 || ! Leader::find($p[0]) || ! ctype_digit($p[1])) { $this->tg->send($chat, 'Format: /bind &lt;leader_id&gt; &lt;telegram_id&gt;'); return true; }
                Leader::where('id', $p[0])->update(['tg_id' => (int) $p[1]]);
                $this->tg->send($chat, '✅ Ulandi.');
                [$ok, $n] = $this->ap->flushPending($p[0]);
                if ($n) { $this->tg->send($chat, "📬 Kutilayotgan murojaatlar: $ok/$n ta yetkazildi."); }
                return true;
            case 'unbind':
                if (! Leader::find($args)) { $this->tg->send($chat, 'Format: /unbind &lt;leader_id&gt;'); return true; }
                Leader::where('id', $args)->update(['tg_id' => null]);
                $this->tg->send($chat, '✅ Uzildi.');
                return true;
            case 'ban':
            case 'unban':
                if (! ctype_digit($args)) { $this->tg->send($chat, 'Format: /ban &lt;telegram_id&gt; yoki /unban &lt;telegram_id&gt;'); return true; }
                TgUser::of((int) $args)->update(['banned' => $cmd === 'ban']);
                $this->tg->send($chat, '✅ Bajarildi.');
                return true;
            case 'stats':
                $this->aStats($chat);
                return true;
        }
        return false;
    }

    // ------------------------------------------------------------ callback tugmalar
    private function callback(array $c): void
    {
        $msg = $c['message'] ?? null;
        if (! $msg || ($msg['chat']['type'] ?? '') !== 'private') {
            return;
        }
        $uid = (int) $c['from']['id'];
        $chat = (int) $msg['chat']['id'];
        $data = (string) ($c['data'] ?? '');
        $user = TgUser::of($uid);
        $lang = $user->lang ?: 'uz';
        [$state, $sd] = $this->st($uid);
        $ack = fn (?string $t = null) => $this->tg->answer($c['id'], $t);

        if (str_starts_with($data, 'lang:')) {
            $l = substr($data, 5);
            if (! isset(I18n::langs()[$l])) { $ack(); return; }
            $user->update(['lang' => $l]);
            $this->scr($chat, I18n::t($l, 'welcome'), $this->menuKb($l));
            $ack(I18n::t($l, 'lang_set'));
            return;
        }
        $ack();

        if ($data === 'cancel') {
            $this->clr($uid);
            $this->scr($chat, I18n::t($lang, 'cancelled'), $this->menuKb($lang));
        } elseif ($data === 'pick') {
            $this->clr($uid);
            $this->pick($chat, $user, $lang);
        } elseif (str_starts_with($data, 'P:')) {
            $kb = $this->leadersKb();
            $txt = $this->leadersText($lang, I18n::t($lang, 'pick'));
            if (isset($msg['text'])) {
                $this->tg->quiet('editMessageText', ['chat_id' => $chat, 'message_id' => $msg['message_id'], 'text' => $txt,
                    'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            } else {
                $this->scr($chat, $txt, $kb);          // kartadan qaytilganda
            }
        } elseif (str_starts_with($data, 'L:')) {
            $ld = Leader::find(explode(':', $data)[1] ?? '');
            if ($ld) {
                $this->sendCard($chat, $ld, $lang, Kb::inline([
                    [Kb::btn(I18n::t($lang, 'write'), "W:{$ld->id}")],
                    [Kb::btn(I18n::t($lang, 'back'), 'P:0')]]));
            }
        } elseif (str_starts_with($data, 'RK:')) {
            $kind = substr($data, 3);
            if (! isset(I18n::t($lang, 'kind')[$kind])) { return; }
            if ($user->banned) { $this->scr($chat, I18n::t($lang, 'banned')); return; }
            $this->clr($uid);
            $this->setSt($uid, null, ['leader' => Leader::ADVISOR, 'kind' => $kind]);
            $this->askNext($chat, $user, $lang, []);
        } elseif (str_starts_with($data, 'W:')) {
            if ($user->banned) { $this->scr($chat, I18n::t($lang, 'banned')); return; }
            $this->clr($uid);
            $this->setSt($uid, null, ['leader' => substr($data, 2)]);
            $this->askNext($chat, $user, $lang, []);
        } elseif (str_starts_with($data, 'S:') && $state === 'form.status') {
            $this->setSt($uid, 'form.phone', ['status' => substr($data, 2)]);
            $kb = ['keyboard' => [[['text' => I18n::t($lang, 'send_phone'), 'request_contact' => true]]],
                'resize_keyboard' => true, 'one_time_keyboard' => true];
            $this->scr($chat, I18n::t($lang, 'ask_phone'), $kb);
        } elseif ($data === 'rewrite' && $state === 'form.confirm') {
            $this->setSt($uid, 'form.text');
            $this->scr($chat, I18n::t($lang, 'ask_text'), $this->cancelKb($lang));
        } elseif ($data === 'go' && $state === 'form.confirm') {
            $this->submit($chat, $user, $lang, $c, $sd);
        } elseif (str_starts_with($data, 'T:')) {
            $tk = Ticket::find((int) substr($data, 2));
            if (! $tk || $tk->user_id !== $uid) { return; }
            $kb = $tk->closed ? null : Kb::inline([[Kb::btn(I18n::t($lang, 'reply_btn'), "UR:{$tk->id}")]]);
            $this->scr($chat, I18n::t($lang, 'ticket_view', ['id' => $tk->id,
                'to' => self::h(Leader::find($tk->leader_id)?->short($lang)), 'st' => I18n::t($lang, $tk->closed ? 'closed' : 'open')]), $kb);
        } elseif ($data === 'pedit') {
            $this->clr($uid);
            $this->setSt($uid, 'form.name', ['profile_only' => true]);
            $this->scr($chat, I18n::t($lang, 'ask_name'), $this->cancelKb($lang));
        } elseif (str_starts_with($data, 'UR:')) {
            $tk = Ticket::find((int) substr($data, 3));
            if (! $tk || $tk->user_id !== $uid) { return; }
            if ($tk->closed) { $this->scr($chat, I18n::t($lang, 'ticket_closed')); return; }
            $this->clr($uid);
            $this->setSt($uid, 'reply.user', ['ticket' => $tk->id]);
            $this->scr($chat, I18n::t($lang, 'ask_reply'), $this->cancelKb($lang));
        } elseif (str_starts_with($data, 'LR:')) {
            $tk = Ticket::find((int) substr($data, 3));
            if (! $tk || ! in_array($tk->leader_id, Appeals::leaderIds($uid), true)) { return; }
            $this->clr($uid);
            $this->setSt($uid, 'reply.leader', ['ticket' => $tk->id]);
            $this->scr($chat, "✍️ <b>#{$tk->id}</b> — javobingizni yozing (matn, rasm, fayl, ovoz).\nBekor qilish: /cancel");
        } elseif (str_starts_with($data, 'AC:')) {
            $tk = Ticket::find((int) substr($data, 3));
            if (! $tk || ! in_array($tk->leader_id, Appeals::leaderIds($uid), true)) { return; }
            // "birinchi bosgan yutadi": faqat hali yangi murojaat qabul qilinadi (atomik)
            $staff = \App\Models\User::where('tg_id', $uid)->first();
            $n = Ticket::whereKey($tk->id)->where('state', 'new')->update(['state' => 'accepted', 'assigned_to' => $staff?->id, 'accepted_at' => now(), 'updated_at' => now()]);
            $tk->refresh();
            $this->tg->quiet('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $msg['message_id'],
                'reply_markup' => $this->ap->leaderKb($tk->id, $tk->closed, $tk->state)]);
            $this->tg->send($chat, $n ? "✅ #{$tk->id} qabul qilindi." : "ℹ️ #{$tk->id} allaqachon qabul qilingan.");
        } elseif (str_starts_with($data, 'LC:')) {
            $tk = Ticket::find((int) substr($data, 3));
            if (! $tk || ! in_array($tk->leader_id, Appeals::leaderIds($uid), true)) { return; }
            $this->ap->close($tk);
            $this->tg->quiet('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $msg['message_id'],
                'reply_markup' => $this->ap->leaderKb($tk->id, true, 'closed')]);
            $this->tg->send($chat, "✅ #{$tk->id} yopildi.");
        } elseif (str_starts_with($data, 'A:')) {
            $this->archCb($chat, $uid, $data);
        }
    }

    // ------------------------------------------------------------ start / tanlash / forma
    private function leadStart(int $chat, int $uid, string $code): void
    {
        $ld = Leader::where('code', $code)->first();
        if (! $ld) { $this->tg->send($chat, '❌ Havola yaroqsiz yoki eskirgan.'); return; }
        $ld->update(['tg_id' => $uid]);
        $this->tg->send($chat, '✅ Siz <b>'.self::h($ld->name_uz).'</b> ('.self::h($ld->post_uz).") sifatida ulandingiz.\n"
            ."Endi sizga yo'llangan murojaatlar shu yerga keladi. Murojaat ostidagi «↩️ Javob berish» tugmasini yoki xabarga reply qilib javob yozing.");
        [$ok, $n] = $this->ap->flushPending($ld->id);
        if ($n) { $this->tg->send($chat, "📬 Kutilayotgan murojaatlar: $ok/$n ta yetkazildi."); }
    }

    /** Saytdan yuborilgan murojaatni Telegramga ulash: /start web_KOD */
    private function webLink(int $chat, TgUser $user, string $code): void
    {
        $lang = $user->lang ?: 'uz';
        $tk = Ticket::where('source', 'web')->where('track_code', strtoupper(trim($code)))->first();
        if (! $tk) { $this->tg->send($chat, I18n::t($lang, 'web_notfound'), $this->menuKb($lang)); return; }
        if ($tk->user_id && (int) $tk->user_id !== $user->tg_id) { $this->tg->send($chat, I18n::t($lang, 'web_taken'), $this->menuKb($lang)); return; }
        $upd = [];
        if (! $user->lang) { $upd['lang'] = $lang = Site::botLang($tk->lang); }
        if (! $user->complete()) { $upd += ['full_name' => $tk->name, 'status' => $tk->status, 'phone' => $tk->phone]; }
        if ($upd) { $user->update($upd); }
        $tk->update(['user_id' => $user->tg_id]);
        $this->clr($user->tg_id);
        $this->tg->send($chat, I18n::t($lang, 'web_linked', ['id' => $tk->id]), $this->menuKb($lang));
        foreach (Message::where('ticket_id', $tk->id)->where('sender', 'leader')->where('delivered', false)->whereNotNull('text')->orderBy('id')->get() as $r) {
            $kb = $tk->closed ? null : Kb::inline([[Kb::btn(I18n::t($lang, 'reply_btn'), "UR:{$tk->id}")]]);
            $s = $this->tg->send($chat, I18n::t($lang, 'leader_answer', ['id' => $tk->id, 'who' => self::h(Leader::find($tk->leader_id)?->short($lang))])
                ."\n\n".self::h($r->text), $kb);
            $this->ap->map($chat, $s['message_id'], $tk->id);
            $r->update(['delivered' => true]);
        }
    }

    private function pick(int $chat, TgUser $u, string $lang): void
    {
        if ($u->banned) { $this->scr($chat, I18n::t($lang, 'banned')); return; }
        if (Leader::ordered()->isEmpty()) { Leader::syncDefaults(); }   // yangi bazada rahbarlar hali kiritilmagan bo'lsa
        $this->scr($chat, $this->leadersText($lang, I18n::t($lang, 'pick')), $this->leadersKb());
    }

    /** «Rektorga murojaat»: avval tur (taklif / e'tiroz), so'ng umumiy forma (ism, status, telefon, matn) */
    private function rectorPick(int $chat, TgUser $u, string $lang): void
    {
        if ($u->banned) { $this->scr($chat, I18n::t($lang, 'banned')); return; }
        $rows = [];
        foreach (I18n::t($lang, 'kind') as $k => $v) {
            $rows[] = [Kb::btn($v, "RK:$k")];
        }
        $rows[] = [Kb::btn(I18n::t($lang, 'cancel'), 'cancel')];
        $this->scr($chat, I18n::t($lang, 'rk_pick'), Kb::inline($rows));
    }

    /** Profil to'liq bo'lsa -> matn, aks holda ism */
    private function askNext(int $chat, TgUser $u, string $lang, array $data): void
    {
        [, $d] = $this->st($u->tg_id);
        if ($u->complete() && empty($d['profile_only'])) {
            $this->setSt($u->tg_id, 'form.text');
            $this->scr($chat, I18n::t($lang, 'using_profile', ['name' => self::h($u->full_name),
                'status' => I18n::status($lang)[$u->status], 'phone' => self::h($u->phone)]).I18n::t($lang, 'ask_text'), $this->cancelKb($lang));
            return;
        }
        $this->setSt($u->tg_id, 'form.name');
        $this->scr($chat, I18n::t($lang, 'ask_name'), $this->cancelKb($lang));
    }

    private function fName(array $m, TgUser $u, string $lang): void
    {
        $chat = (int) $m['chat']['id'];
        $name = trim(preg_replace('/\s+/u', ' ', $m['text']));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 80) {
            $this->scr($chat, I18n::t($lang, 'ask_name'));
            return;
        }
        $this->setSt($u->tg_id, 'form.status', ['name' => $name]);
        $rows = [];
        foreach (I18n::status($lang) as $k => $v) {
            $rows[] = [Kb::btn($v, "S:$k")];
        }
        $this->scr($chat, I18n::t($lang, 'ask_status'), Kb::inline($rows));
    }

    private function fPhone(array $m, TgUser $u, string $lang, array $d): void
    {
        $chat = (int) $m['chat']['id'];
        $c = $m['contact'] ?? null;
        $raw = $c ? ($c['phone_number'] ?? '') : ($m['text'] ?? '');
        if ($c && ! empty($c['user_id']) && $c['user_id'] != $u->tg_id) {
            $this->scr($chat, I18n::t($lang, 'bad_phone'));
            return;
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) < 9 || strlen($digits) > 15 || ! preg_match('/^\+?[\d\s\-()]+$/', trim($raw))) {
            $this->scr($chat, I18n::t($lang, 'bad_phone'));
            return;
        }
        $phone = strlen($digits) > 9 ? '+'.$digits : '+998'.$digits;
        $u->update(['full_name' => $d['name'] ?? $u->full_name, 'status' => $d['status'] ?? $u->status, 'phone' => $phone]);
        $this->scr($chat, '👌', ['remove_keyboard' => true]);
        if (! empty($d['profile_only'])) {
            $this->clr($u->tg_id);
            $this->showProfile($chat, $u->tg_id, $lang);
            return;
        }
        $this->setSt($u->tg_id, 'form.text');
        $this->scr($chat, I18n::t($lang, 'ask_text'), $this->cancelKb($lang));
    }

    // ------------------------------------------------------------ matn / media qabul qilish (albom bilan)
    private function contentGate(array $m): void
    {
        $chat = (int) $m['chat']['id'];
        if (empty($m['media_group_id'])) {
            $this->content($m, [$m['message_id']]);
            return;
        }
        $key = ['chat_id' => $chat, 'media_group_id' => $m['media_group_id']];
        DB::table('album_items')->insertOrIgnore($key + ['message_id' => $m['message_id']]);
        if (DB::table('album_groups')->insertOrIgnore($key)) {       // birinchi kelgan rasm albomni kuzatadi
            ProcessAlbum::dispatch($m)->delay(now()->addSeconds(config('murojaat.album_wait')));
        }
    }

    /** Albom yig'ilgach (yoki bitta xabar uchun) holatga qarab ishlov beradi */
    public function content(array $m, array $ids): void
    {
        $uid = (int) $m['from']['id'];
        [$state, $d] = $this->st($uid);
        match ($state) {
            'form.text' => $this->fText($m, $ids),
            'reply.user' => $this->replyUser($m, $d, $ids),
            'reply.leader' => $this->replyLeader($m, $d, $ids),
            default => null,
        };
    }

    private function replyUser(array $m, array $d, array $ids): void
    {
        $this->clr((int) $m['from']['id']);
        $tk = Ticket::find($d['ticket'] ?? 0);
        if ($tk) { $this->userToLeader($m, $tk, $ids); }
    }

    private function replyLeader(array $m, array $d, array $ids): void
    {
        $this->clr((int) $m['from']['id']);
        $tk = Ticket::find($d['ticket'] ?? 0);
        if ($tk) { $this->leaderToUser($m, $tk, $ids); }
    }

    private function fText(array $m, array $ids): void
    {
        $uid = (int) $m['from']['id'];
        $chat = (int) $m['chat']['id'];
        $lang = $this->lang($uid);
        $max = config('murojaat.max_text');
        if (isset($m['text']) && mb_strlen($m['text']) > $max) { $this->scr($chat, I18n::t($lang, 'too_long', ['n' => $max])); return; }
        if (! empty($m['caption']) && mb_strlen($m['caption']) > 1000) { $this->scr($chat, I18n::t($lang, 'too_long', ['n' => 1000])); return; }
        [, $d] = $this->st($uid);
        $u = TgUser::of($uid);
        $ld = Leader::find($d['leader'] ?? '');
        if (! $ld) { $this->clr($uid); return; }
        $this->setSt($uid, 'form.confirm', ['src_chat' => $chat, 'src_msg' => $ids[0], 'src_ids' => $ids,
            'src_gid' => $m['media_group_id'] ?? null, 'src_text' => $m['text'] ?? null]);
        $to = $ld->short($lang).' — '.$ld->name($lang);
        if (! empty($d['kind'])) {
            $to = $ld->short($lang).' · '.(I18n::t($lang, 'kind')[$d['kind']] ?? $d['kind']);
        }
        $kw = ['to' => self::h($to), 'name' => self::h($u->full_name),
            'status' => I18n::status($lang)[$u->status] ?? '', 'phone' => self::h($u->phone)];
        $body = isset($m['text']) ? I18n::t($lang, 'confirm', $kw + ['text' => self::h($m['text'])]) : I18n::t($lang, 'confirm_media', $kw);
        $this->scr($chat, $body, Kb::inline([
            [Kb::btn(I18n::t($lang, 'send'), 'go')],
            [Kb::btn(I18n::t($lang, 'edit_text'), 'rewrite')],
            [Kb::btn(I18n::t($lang, 'cancel'), 'cancel')]]));
    }

    private function submit(int $chat, TgUser $u, string $lang, array $c, array $d): void
    {
        $this->clr($u->tg_id);
        $this->wipe($chat);
        if ($u->banned) { $this->tg->send($chat, I18n::t($lang, 'banned')); return; }
        if ($this->ap->recentCount($u->tg_id) >= config('murojaat.max_per_hour')) {
            $this->tg->send($chat, I18n::t($lang, 'ratelimit', ['n' => config('murojaat.max_per_hour')]), $this->menuKb($lang));
            return;
        }
        $ld = Leader::find($d['leader'] ?? '');
        if (! $ld) { return; }
        $t = $this->ap->create($u, $ld->id, $c['from']['username'] ?? null, $d['kind'] ?? null);
        $msg = $this->ap->addMsg($t, 'user', $d['src_chat'] ?? null, $d['src_msg'] ?? null, false, $d['src_text'] ?? null, $d['src_ids'] ?? []);
        if ($t->kind && config('murojaat.site_url')) {      // Rektor saytiga ham uzatiladi (sozlangan bo'lsa)
            ForwardToSite::dispatch($t->id);
        }
        if ($this->ap->deliverUserMsg($msg)) {
            $this->tg->send($chat, I18n::t($lang, 'sent', ['id' => $t->id]), $this->menuKb($lang));
        } else {
            $this->tg->send($chat, I18n::t($lang, 'sent_pending', ['id' => $t->id]), $this->menuKb($lang));
            $this->ap->pendingWarning($t, $ld);
        }
    }

    // ------------------------------------------------------------ murojaatlarim / profil
    private function myAppeals(int $chat, int $uid, string $lang): void
    {
        $rows = Ticket::where('user_id', $uid)->orderByDesc('id')->limit(10)->get();
        if ($rows->isEmpty()) { $this->scr($chat, I18n::t($lang, 'no_appeals')); return; }
        $kb = $rows->map(fn ($r) => [Kb::btn("#{$r->id} · ".(Leader::find($r->leader_id)?->short($lang) ?? '').' · '.($r->closed ? '⚪️' : '🟢'), "T:{$r->id}")])->all();
        $this->scr($chat, I18n::t($lang, 'my_title'), Kb::inline($kb));
    }

    private function showProfile(int $chat, int $uid, string $lang): void
    {
        $u = TgUser::of($uid);
        if (! $u->complete()) { $this->scr($chat, I18n::t($lang, 'profile_empty'), $this->menuKb($lang)); return; }
        $this->scr($chat, I18n::t($lang, 'profile', ['name' => self::h($u->full_name),
            'status' => I18n::status($lang)[$u->status] ?? '', 'phone' => self::h($u->phone)]),
            Kb::inline([[Kb::btn(I18n::t($lang, 'profile_edit'), 'pedit')]]));
    }

    // ------------------------------------------------------------ yozishma
    private function userToLeader(array $m, Ticket $tk, array $ids): void
    {
        $chat = (int) $m['chat']['id'];
        $lang = $this->lang((int) $m['from']['id']);
        if ($tk->closed) { $this->done($chat, I18n::t($lang, 'ticket_closed')); return; }
        $row = $this->ap->addMsg($tk, 'user', $chat, $ids[0], false, $m['text'] ?? null, $ids);
        $ok = $this->ap->deliverUserMsg($row);
        $this->done($chat, $ok ? I18n::t($lang, 'user_reply_sent') : I18n::t($lang, 'sent_pending', ['id' => $tk->id]));
    }

    private function leaderToUser(array $m, Ticket $tk, array $ids): void
    {
        $chat = (int) $m['chat']['id'];
        $ok = $this->ap->deliverLeaderCopy($tk, $chat, $ids, $m['text'] ?? null);
        if (! $tk->user_id) {      // sayt orqali yuborgan, Telegramga ulanmagan murojaatchi
            $this->done($chat, $ok ? "✅ Javob saqlandi: murojaatchi uni saytdagi holat sahifasida ko'radi (u Telegramga ulanmagan)."
                : "⚠️ Murojaatchi Telegramga ulanmagan: faqat matnli javob yuborish mumkin (saytda ko'rinadi).");
            return;
        }
        $this->done($chat, $ok ? '✅ Yuborildi.' : "⚠️ Foydalanuvchiga yetkazib bo'lmadi (botni bloklagan bo'lishi mumkin).");
    }

    // ------------------------------------------------------------ arxiv: yil -> oy -> kun -> murojaat
    private function archYears(int $chat, int $uid): void
    {
        $q = Appeals::visible($uid);
        if (! $q) { $this->scr($chat, "⛔️ Bu bo'lim faqat adminlar va rahbarlar uchun."); return; }
        $by = $q->get(['id', 'created_at'])->groupBy(fn ($t) => Appeals::local($t->created_at)->format('Y'))->sortKeysDesc();
        if ($by->isEmpty()) { $this->scr($chat, '📂 Murojaatlar hali yo\'q.'); return; }
        $kb = Kb::grid($by->map(fn ($g, $y) => Kb::btn("$y (".count($g).')', "A:m:$y"))->values()->all(), 2);
        $this->scr($chat, "📂 <b>Murojaatlar</b>\nYilni tanlang:", Kb::inline($kb));
    }

    private function archCb(int $chat, int $uid, string $data): void
    {
        $q = Appeals::visible($uid);
        if (! $q) { return; }
        $p = explode(':', $data);
        $kind = $p[1] ?? '';
        $arg = $p[2] ?? '';
        if ($kind === 'y') { $this->archYears($chat, $uid); return; }
        if ($kind === 'm' && preg_match('/^\d{4}$/', $arg)) {
            $by = $q->get(['id', 'created_at'])->map(fn ($t) => Appeals::local($t->created_at))->filter(fn ($d) => $d->format('Y') === $arg)
                ->groupBy(fn ($d) => $d->format('m'))->sortKeysDesc();
            $kb = Kb::grid($by->map(fn ($g, $mo) => Kb::btn(self::MONTHS[(int) $mo].' ('.count($g).')', "A:d:$arg-$mo"))->values()->all(), 2);
            $kb[] = [Kb::btn('⬅️ Orqaga', 'A:y')];
            $this->scr($chat, "📂 <b>$arg</b>\nOyni tanlang:", Kb::inline($kb));
        } elseif ($kind === 'd' && preg_match('/^\d{4}-\d{2}$/', $arg)) {
            $by = $q->get(['id', 'created_at'])->map(fn ($t) => Appeals::local($t->created_at))->filter(fn ($d) => $d->format('Y-m') === $arg)
                ->groupBy(fn ($d) => $d->format('d'))->sortKeysDesc();
            $kb = Kb::grid($by->map(fn ($g, $d) => Kb::btn((int) $d.'-kun ('.count($g).')', "A:t:$arg-$d"))->values()->all(), 3);
            $kb[] = [Kb::btn('⬅️ Orqaga', 'A:m:'.substr($arg, 0, 4))];
            [$y, $mo] = explode('-', $arg);
            $this->scr($chat, '📂 <b>'.self::MONTHS[(int) $mo]." $y</b>\nKunni tanlang:", Kb::inline($kb));
        } elseif ($kind === 't' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arg)) {
            $rows = $q->orderByDesc('id')->get()->filter(fn ($t) => Appeals::local($t->created_at)->format('Y-m-d') === $arg)->take(80);
            $kb = Kb::grid($rows->map(fn ($r) => Kb::btn("#{$r->id} ".($r->closed ? '⚪️' : '🟢').' '.mb_substr(Leader::find($r->leader_id)?->short('uz') ?? '', 0, 16), "A:v:{$r->id}"))->values()->all(), 2);
            $kb[] = [Kb::btn('⬅️ Orqaga', 'A:d:'.substr($arg, 0, 7))];
            [$y, $mo, $d] = explode('-', $arg);
            $this->scr($chat, '📂 <b>'.(int) $d.'-'.mb_strtolower(self::MONTHS[(int) $mo])." $y</b>\nMurojaat raqamini tanlang (🟢 ochiq, ⚪️ yopilgan):", Kb::inline($kb));
        } elseif ($kind === 'v' && ctype_digit($arg)) {
            $tk = (clone $q)->where('id', (int) $arg)->first();
            if (! $tk) { return; }
            $this->archTicket($chat, $tk);
        }
    }

    private function archTicket(int $chat, Ticket $tk): void
    {
        $ld = Leader::find($tk->leader_id);
        $uname = $tk->username ? '@'.$tk->username : '—';
        $kind = $tk->kind ? ' · '.(I18n::t('uz', 'kind')[$tk->kind] ?? $tk->kind) : '';
        $head = "📨 <b>Murojaat #{$tk->id}</b>{$kind} — ".($tk->closed ? '⚪️ yopilgan' : '🟢 ochiq')."\n🎯 ".self::h($ld?->name_uz).' ('.self::h($ld?->post_uz).")\n"
            .'👤 '.self::h($tk->name).' · '.(I18n::status('uz')[$tk->status] ?? '')."\n📞 ".self::h($tk->phone)." · {$uname} · <code>{$tk->user_id}</code>\n";
        $body = '';
        $media = [];
        foreach ($tk->messages()->orderBy('id')->get() as $r) {
            $who = $r->sender === 'user' ? '👤' : '🧑‍💼';
            $t = Appeals::local($r->created_at)->format('d.m H:i');
            if ($r->text) {
                $body .= "\n$who <i>$t</i>\n".self::h($r->text)."\n";
            } else {
                $body .= "\n$who <i>$t</i>\n📎 (fayl / rasm / ovoz — pastda)\n";
                $media[] = $r;
            }
        }
        $day = Appeals::local($tk->created_at)->format('Y-m-d');
        $old = $this->takeEph($chat);
        foreach ($media as $r) {         // media avval yuboriladi, ekran xabari oxirida (tugma doim pastda)
            try {
                $sent = $r->ids ? $this->tg->copyMany($chat, (int) $r->src_chat, $r->idList()) : [$this->tg->copy($chat, (int) $r->src_chat, (int) $r->src_msg)];
                foreach ($sent as $s) { $this->track($chat, $s['message_id']); }
            } catch (\Throwable $e) {
            }
        }
        $sm = $this->tg->send($chat, mb_substr($head.$body, 0, 3900), Kb::inline([[Kb::btn('⬅️ Orqaga', "A:t:$day")]]));
        $this->track($chat, $sm['message_id']);
        $this->dropMessages($chat, $old);
    }

    // ------------------------------------------------------------ qidiruv / fallback
    private function fallback(array $m, string $lang, ?string $state): void
    {
        if ($state || ! isset($m['text']) || str_starts_with($m['text'], '/')) {
            return;
        }
        $chat = (int) $m['chat']['id'];
        $q = mb_strtolower(trim($m['text']));
        if (mb_strlen($q) >= 3) {
            $found = Leader::ordered()->filter(function ($l) use ($q) {
                foreach (['uz', 'ru', 'en'] as $x) {
                    foreach ([$l->name($x), $l->post($x), $l->short($x)] as $s) {
                        if (str_contains(mb_strtolower($s), $q)) { return true; }
                    }
                }
                return false;
            })->values();
            if ($found->isNotEmpty()) {
                $this->tg->send($chat, $this->leadersText($lang, I18n::t($lang, 'search_res'), $found), $this->leadersKb($found));
                return;
            }
        }
        $this->tg->send($chat, I18n::t($lang, 'nomatch'), $this->menuKb($lang));
    }

    // ------------------------------------------------------------ admin
    private function aLeaders(int $chat): void
    {
        $uname = config('murojaat.bot_username') ?: ($this->tg->quiet('getMe')['username'] ?? 'bot');
        $lines = ["<b>Rahbarlar va ulanish havolalari</b>\n(rahbar havolani o'z Telegramida ochib «Start» bosadi)\n"];
        foreach (Leader::ordered(true) as $l) {
            $st = $l->tg_id ? "✅ <code>{$l->tg_id}</code>" : '❌ ulanmagan';
            $p = preg_split('/\s+/', $l->name_uz);
            $ini = count($p) > 1 ? $p[0].' '.implode('.', array_map(fn ($x) => mb_substr($x, 0, 1), array_slice($p, 1, 2))).'.' : $l->name_uz;
            $lines[] = '<b>'.self::h($l->short('uz')).'</b> — '.self::h($ini)."\nid: <code>{$l->id}</code> · $st\nhttps://t.me/$uname?start=lead_{$l->code}\n";
        }
        foreach (str_split(implode("\n", $lines), 3800) as $chunk) {
            $this->tg->send($chat, $chunk);
        }
    }

    private function aEditTexts(int $chat, string $args, string $key): void
    {
        $a = preg_split('/\s+/', $args, 3);
        if (count($a) < 3 || ! Leader::find($a[0]) || ! in_array($a[1], ['uz', 'ru', 'en'], true)) { $this->tg->send($chat, self::HELP_EDIT); return; }
        try {
            $l = $this->la->updateTexts($a[0], $key === 'name' ? [$a[1] => $a[2]] : null, $key === 'post' ? [$a[1] => $a[2]] : null);
        } catch (EditError $e) {
            $this->tg->send($chat, "⚠️ Matn 2–200 belgi bo'lishi kerak (yoki id noto'g'ri).");
            return;
        }
        $this->tg->send($chat, '✅ '.self::h($l->name_uz).' — '.self::h($l->post_uz));
    }

    /** Eng yaxshi sifat uchun rasmni «Fayl» (Document) sifatida yuboring — Telegram uni siqmaydi. */
    private function aSetPhoto(int $chat, array $m): void
    {
        $parts = preg_split('/\s+/', trim($m['caption']));
        if (count($parts) < 2 || ! Leader::find($parts[1])) { $this->tg->send($chat, self::HELP_EDIT); return; }
        $doc = $m['document'] ?? null;
        if ($doc && ! str_starts_with($doc['mime_type'] ?? '', 'image/')) { $this->tg->send($chat, '⚠️ Faqat rasm fayli (JPG/PNG/WEBP).'); return; }
        $fileId = $doc['file_id'] ?? end($m['photo'])['file_id'];
        try {
            $f = $this->tg->call('getFile', ['file_id' => $fileId]);
            $bin = \Illuminate\Support\Facades\Http::timeout(60)->connectTimeout(15)->withOptions(config('murojaat.tg_ipv4') ? ['force_ip_resolve' => 'v4'] : [])->get('https://api.telegram.org/file/bot'.config('murojaat.bot_token').'/'.$f['file_path'])->body();
            $this->la->setPhoto($parts[1], $bin);
        } catch (EditError $e) {
            $this->tg->send($chat, '⚠️ Rasm qabul qilinmadi ('.$e->getMessage().'). JPG/PNG/WEBP, 8 MB gacha.');
            return;
        } catch (TelegramError $e) {
            $this->tg->send($chat, '⚠️ Rasmni yuklab bo\'lmadi: '.self::h($e->getMessage()));
            return;
        }
        Cache::forget('card_fid:'.Leader::find($parts[1])->card);
        $this->tg->send($chat, '✅ Rasm yangilandi (4:5 formatga keltirildi).'.($doc ? '' : "\nℹ️ Eng yaxshi sifat uchun keyingi safar rasmni «Fayl» sifatida yuboring (siqilmaydi)."));
    }

    private function aStats(int $chat): void
    {
        $per = Ticket::selectRaw('leader_id, count(*) n')->groupBy('leader_id')->orderByDesc('n')->get();
        $lines = ['👥 Foydalanuvchilar: '.TgUser::count()."\n📨 Murojaatlar: ".Ticket::count().' (ochiq: '.Ticket::where('closed', false)->count().")\n"];
        foreach ($per as $r) {
            $lines[] = '• '.self::h(Leader::find($r->leader_id)?->short('uz')).': '.$r->n;
        }
        $this->tg->send($chat, implode("\n", $lines));
    }
}
