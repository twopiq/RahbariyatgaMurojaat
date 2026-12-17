<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Support\I18n;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** «Rektorga murojaat» ni rektor saytiga JSON ko'rinishida yuboradi (RECTOR_SITE_URL sozlangan bo'lsa). */
class ForwardToSite implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $ticketId) {}

    public function backoff(): array { return [30, 120, 600, 1800]; }

    public function handle(): void
    {
        $url = config('murojaat.site_url');
        $t = Ticket::with('messages')->find($this->ticketId);
        if (! $url || ! $t) {
            return;
        }
        $first = $t->messages->where('sender', 'user')->sortBy('id')->first();
        $req = Http::acceptJson()->timeout(15);
        if ($token = config('murojaat.site_token')) {
            $req = $req->withToken($token);
        }
        $req->post($url, [
            'id' => $t->id,
            'kind' => $t->kind,
            'audience' => $t->status,
            'audience_label' => I18n::status('uz')[$t->status] ?? $t->status,
            'name' => $t->name,
            'phone' => $t->phone,
            'text' => $first?->text,
            'has_media' => $first && ! $first->text,     // rasm / fayl / ovoz Telegramda qoladi
            'created_at' => $t->created_at->toIso8601String(),
        ])->throw();
    }
}
