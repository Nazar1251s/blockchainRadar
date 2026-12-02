<?php

namespace App\Enum;

/**
 * Зовнішні сервіси, з яких беремо дані про транзакції та курси.
 * Значення зберігаються в БД: змінювати лише разом з міграцією.
 */
enum Provider: string
{
    case Cryptoapis = 'cryptoapis';
    case Blockchain = 'blockchain';
    case Blockchair = 'blockchair';
}
