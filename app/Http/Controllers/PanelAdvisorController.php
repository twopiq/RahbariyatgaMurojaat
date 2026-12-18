<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Leader;
use App\Models\TgUser;
use App\Services\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Maslahatchining Telegram ulanishi: holat, havola, uzish va yangi havola yaratish (eski profil ma'lumotlari o'chadi) */
class PanelAdvisorController extends Controller
{
    private function advisor(): Leader
    {
        return Leader::findOrFail(Leader::ADVISOR);
    }

    public function index(): View
    {
        $l = $this->advisor();
        $bot = config('murojaat.bot_username');
        return view('panel.advisor', ['l' => $l, 'link' => $bot ? "https://t.me/$bot?start=lead_{$l->code}" : null]);
    }

    public function reset(Request $r, Telegram $tg): RedirectResponse
    {
        $l = $this->advisor();
        $old = $l->tg_id ? (int) $l->tg_id : null;
        $hadTg = $old !== null;

        if ($old) {
            try { $tg->send($old, 'ℹ️ Bu Telegram hisobi maslahatchi sifatida uzildi. Ma‘lumotlaringiz o‘chirildi.'); } catch (\Throwable) {}
        }
        DB::transaction(function () use ($l, $old) {
            if ($old) {
                // Eski profilning bot ma'lumotlari: profil, holat, yozishmadagi xabar xaritasi, vaqtinchalik xabarlar, albomlar
                TgUser::where('tg_id', $old)->delete();
                DB::table('bot_states')->where('tg_id', $old)->delete();
                foreach (['msg_map', 'eph_messages', 'album_groups', 'album_items'] as $t) {
                    DB::table($t)->where('chat_id', $old)->delete();
                }
            }
            $l->update(['tg_id' => null, 'code' => Str::random(12)]);
        });
        AuditLog::log('advisor.reset', $r->user(), null, ['had_telegram' => $hadTg]);

        return redirect()->route('panel.advisor')->with('ok', $hadTg
            ? 'Eski ulanish uzildi, eski profil ma‘lumotlari o‘chirildi. Yangi havola tayyor.'
            : 'Yangi havola yaratildi.');
    }
}
