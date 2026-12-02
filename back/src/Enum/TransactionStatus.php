<?php

namespace App\Enum;

/**
 * Значення зберігаються в БД (blockchain_transaction.status): змінювати лише разом з міграцією.
 */
enum TransactionStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Invalid = 'invalid';
}
