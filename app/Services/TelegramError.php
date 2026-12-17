<?php

namespace App\Services;

class TelegramError extends \RuntimeException
{
    public function __construct(string $m, public int $apiCode = 0)
    {
        parent::__construct($m, $apiCode);
    }

    /** Foydalanuvchi botni bloklagan / xabar topilmagan va hokazo */
    public function undeliverable(): bool
    {
        return in_array($this->apiCode, [400, 403], true);
    }
}
