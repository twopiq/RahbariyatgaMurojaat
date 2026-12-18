<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Panel ruxsatlari (maxfiylik): admin ro'yxat, holat va statistikani ko'radi; murojaat matni va murojaatchi shaxsi
 * faqat qabul qiluvchi moderatorga ochiq. Admin uni sabab yozib vaqtincha ochadi (audit jurnaliga tushadi).
 */
class Access
{
    public const REVEAL_MINUTES = 30;

    /** Foydalanuvchi ko'ra oladigan murojaatlar (ro'yxat darajasida) */
    public static function scope(User $u): Builder
    {
        if ($u->isAdmin()) {
            return Ticket::query();
        }
        // Maslahatchi sifatida har qanday faol moderator barcha murojaatlarni (bot va sayt, eski va yangi) ko'radi:
        // Telegram profili almashsa yoki boshqa moderator akkaunti bilan kirilsa ham ko'rinish yo'qolmaydi.
        return $u->role === 'moderator' ? Ticket::query() : Ticket::whereRaw('1 = 0');
    }

    public static function inScope(User $u, Ticket $t): bool
    {
        return self::scope($u)->whereKey($t->id)->exists();
    }

    /** Moderator (maslahatchi) murojaat matni va murojaatchi shaxsini ko'ra oladi */
    public static function isRecipient(User $u, Ticket $t): bool
    {
        return $u->role === 'moderator';
    }

    public static function revealed(Ticket $t): bool
    {
        return (int) session("reveal.{$t->id}", 0) > time();
    }

    public static function reveal(Ticket $t): void
    {
        session(["reveal.{$t->id}" => time() + self::REVEAL_MINUTES * 60]);
    }

    /** Matn, fayllar va murojaatchi shaxsini ko'rish / javob yozish huquqi */
    public static function canSeeContent(User $u, Ticket $t): bool
    {
        return self::isRecipient($u, $t) || ($u->isAdmin() && self::revealed($t));
    }

    public static function maskName(string $name): string
    {
        return implode(' ', array_map(fn ($w) => mb_substr($w, 0, 1).str_repeat('•', max(2, min(5, mb_strlen($w) - 1))), preg_split('/\s+/u', trim($name))));
    }

    public static function maskPhone(string $phone): string
    {
        return mb_substr($phone, 0, 4).' •• ••• '.mb_substr($phone, -2);
    }
}
