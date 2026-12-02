<?php

namespace App\Enum;

/**
 * На якому етапі транзакції зафіксовано курс. Значення зберігаються в БД (transaction_rate.stage).
 */
enum TransactionStage: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
}
