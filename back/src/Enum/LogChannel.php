<?php

namespace App\Enum;

/**
 * Звідки запис системного логу. Значення зберігаються в БД (system_log.channel).
 */
enum LogChannel: string
{
    /** Вхід і вихід */
    case Auth = 'auth';
    /** Зміни через API адмінки */
    case Admin = 'admin';
    /** Виявлення й зміна статусу транзакцій */
    case Transactions = 'transactions';
    /** Зовнішні сервіси: blockchain.info, Crypto APIs, Ollama */
    case Providers = 'providers';
    /** Команди, розклад, збої сервера */
    case System = 'system';
}
