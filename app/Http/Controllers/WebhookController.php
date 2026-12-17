<?php

namespace App\Http\Controllers;

use App\Bot\BotHandler;
use App\Services\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Telegram webhook: har doim 200 qaytaradi (aks holda Telegram bir xil update ni qayta yuboraveradi). */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, BotHandler $bot)
    {
        if (! hash_equals(Telegram::webhookSecret(), $secret)) {
            abort(404);
        }
        $header = $request->header('X-Telegram-Bot-Api-Secret-Token');
        if ($header !== null && ! hash_equals(Telegram::webhookSecret(), $header)) {
            abort(403);
        }
        try {
            $bot->handle($request->json()->all());
        } catch (\Throwable $e) {
            Log::error('Bot xatosi: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
        return response()->json(['ok' => true]);
    }
}
