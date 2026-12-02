<?php

namespace App\Provider\Blockchair;

use App\Provider\Http\ProxiedHttpClient;
use App\Provider\ProviderException;

/**
 * api.blockchair.com (публічний; запити через проксі).
 */
class BlockchairClient
{
    public function __construct(private readonly ProxiedHttpClient $http)
    {
    }

    /** Поточний ринковий курс BTC у доларах (історичного курсу безкоштовне API не дає) */
    public function marketPriceUsd(): string
    {
        $data = $this->http->getJson('https://api.blockchair.com/bitcoin/stats');
        $price = $data['data']['market_price_usd'] ?? null;
        if (!is_numeric($price)) {
            throw new ProviderException('У stats немає market_price_usd');
        }

        return (string) $price;
    }
}
