<?php

namespace App\Provider\Blockchain;

use App\Provider\Http\ProxiedHttpClient;
use App\Provider\ProviderException;

/**
 * blockchain.info / api.blockchain.com (публічні, без ключа; запити через проксі).
 */
class BlockchainInfoClient
{
    /** Скільки адрес приймає multiaddr за раз (як у старому проєкті) */
    public const int MULTIADDR_BATCH = 17;

    public function __construct(private readonly ProxiedHttpClient $http)
    {
    }

    /** Останній курс BTC у доларах з https://blockchain.info/ticker */
    public function tickerUsd(): string
    {
        $data = $this->http->getJson('https://blockchain.info/ticker');
        $last = $data['USD']['last'] ?? null;
        if (!is_numeric($last)) {
            throw new ProviderException('У ticker немає USD.last');
        }

        return (string) $last;
    }

    /**
     * Останні транзакції адрес (до 100).
     *
     * @param list<string> $addresses
     *
     * @return list<array<mixed>>
     */
    public function multiaddr(array $addresses): array
    {
        $data = $this->http->getJson('https://blockchain.info/multiaddr?n=100&active='.rawurlencode(implode('|', $addresses)));
        if (!isset($data['txs']) || !\is_array($data['txs'])) {
            throw new ProviderException('У відповіді multiaddr немає txs');
        }

        return $data['txs'];
    }

    /**
     * Транзакція за хешем; null — blockchain.info її не знає (наприклад, випала з mempool).
     *
     * @return array<mixed>|null
     */
    public function rawtx(string $hash): ?array
    {
        try {
            return $this->http->getJson('https://blockchain.info/rawtx/'.rawurlencode($hash));
        } catch (ProviderException $e) {
            if (404 === $e->statusCode || ($e->statusCode >= 400 && $e->statusCode < 500 && str_contains(strtolower($e->getMessage()), 'not found'))) {
                return null;
            }
            throw $e;
        }
    }
}
