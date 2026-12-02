<?php

namespace App\Provider\Http;

use App\Provider\ProviderException;

/**
 * Внутрішній сигнал ProxiedHttpClient: спробувати інший проксі.
 *
 * @internal
 */
final class RetryableException extends \RuntimeException
{
    public function __construct(ProviderException $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
    }
}
