<?php

namespace App\Enum;

/**
 * Яким каналом виявили транзакцію. Значення зберігаються в БД (blockchain_transaction.source).
 */
enum TransactionSource: string
{
    /** Опитування blockchain.info/multiaddr */
    case BlockchainPoll = 'blockchain_poll';
    /** Websocket ws.blockchain.info (mempool) */
    case BlockchainSocket = 'blockchain_socket';
    /** Перевірка за хешем (blockchain.info/rawtx) */
    case BlockchainHash = 'blockchain_hash';
    /** Вебхук Crypto APIs */
    case CryptoapisWebhook = 'cryptoapis_webhook';
    /** Створено вручну (фікстури, тести) */
    case Manual = 'manual';
}
