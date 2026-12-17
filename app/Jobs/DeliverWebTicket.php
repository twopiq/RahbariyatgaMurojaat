<?php

namespace App\Jobs;

use App\Models\Leader;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Appeals;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sayt orqali kelgan murojaatni Rektor maslahatchisiga (Telegram) yetkazadi. Xato bo'lsa qayta uriniladi. */
class DeliverWebTicket implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public int $ticketId) {}

    public function backoff(): array { return [20, 60, 180, 600, 1800]; }

    public function handle(Appeals $ap): void
    {
        $t = Ticket::find($this->ticketId);
        $m = $t ? Message::where('ticket_id', $t->id)->where('delivered', false)->orderBy('id')->first() : null;
        if (! $m) {
            return;
        }
        $ld = Leader::find($t->leader_id);
        if (! $ld || ! $ld->tg_id) {              // maslahatchi hali ulanmagan: /bind yoki havola orqali ulanganda yetkaziladi
            $ap->pendingWarning($t, $ld ?? new Leader(['name_uz' => $t->leader_id]));
            return;
        }
        if (! $ap->deliverUserMsg($m)) {
            throw new \RuntimeException("Murojaat #{$t->id} maslahatchiga yetkazilmadi");
        }
    }
}
