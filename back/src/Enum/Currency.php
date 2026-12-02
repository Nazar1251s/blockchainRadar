<?php

namespace App\Enum;

/**
 * Значення зберігаються в БД (chain.currency): наявні змінювати лише разом з міграцією.
 */
enum Currency: string
{
    case Bitcoin = 'bitcoin';

    public function symbol(): string
    {
        return match ($this) {
            self::Bitcoin => 'BTC',
        };
    }
}
