<?php

namespace App\Provider;

/**
 * Зовнішній сервіс не відповів або відповів помилкою.
 */
class ProviderException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        /** Код помилки провайдера, якщо він його дав (наприклад, у Crypto APIs) */
        public readonly ?string $errorCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
