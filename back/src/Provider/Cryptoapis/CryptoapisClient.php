<?php

namespace App\Provider\Cryptoapis;

use App\Entity\CryptoapisSubscription;
use App\Provider\ProviderException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * rest.cryptoapis.io для Bitcoin. Запити напряму (як у старому проєкті), ключ у заголовку X-API-Key.
 *
 * CRYPTO_APIS_API_VERSION: 1 — шляхи /v2/..., 2 — новіші шляхи без /v2 (обидва варіанти були в старому коді).
 * Порожній CRYPTO_APIS_TOKEN — інтеграцію вимкнено (isEnabled() = false).
 */
class CryptoapisClient
{
    private const string BASE = 'https://rest.cryptoapis.io';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'CRYPTO_APIS_TOKEN')]
        private readonly string $token,
        #[Autowire(env: 'CRYPTO_APIS_API_VERSION')]
        private readonly string $apiVersion,
        #[Autowire(env: 'CRYPTO_APIS_NETWORK')]
        private readonly string $network,
        #[Autowire(env: 'CRYPTO_APIS_CALLBACK_SECRET')]
        private readonly string $callbackSecret,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== trim($this->token);
    }

    /** Курс BTC у доларах на момент часу */
    public function exchangeRateUsd(\DateTimeImmutable $at): string
    {
        $path = $this->isV1()
            ? '/v2/market-data/exchange-rates/by-symbols/btc/usd'
            : '/market-data/exchange-rates/by-symbol/btc/usd';
        $data = $this->request('GET', $path, ['calculationTimestamp' => $at->getTimestamp()]);
        $rate = $data['data']['item']['rate'] ?? null;
        if (!is_numeric($rate)) {
            throw new ProviderException('У відповіді немає data.item.rate');
        }

        return (string) $rate;
    }

    /**
     * Дані транзакції: комісія, відправники, отримувачі.
     *
     * @return array<mixed> data.item
     */
    public function transaction(string $hash): array
    {
        $path = $this->isV1()
            ? "/v2/blockchain-data/bitcoin/{$this->chain()}/transactions/".rawurlencode($hash)
            : "/transactions/utxo/bitcoin/{$this->chain()}/".rawurlencode($hash);

        return $this->request('GET', $path)['data']['item'] ?? [];
    }

    /**
     * Створює підписку на події адреси. Повертає data.item (referenceId, isActive, callbackUrl...).
     *
     * @return array<mixed>
     *
     * @throws ProviderException з errorCode (наприклад, blockchain_events_callbacks_limit_reached)
     */
    public function createSubscription(string $eventType, string $address, string $callbackUrl): array
    {
        $confirmed = CryptoapisSubscription::COINS_CONFIRMED === $eventType;
        $slug = $confirmed ? 'address-coins-transactions-confirmed' : 'address-coins-transactions-unconfirmed';
        $path = $this->isV1()
            ? "/v2/blockchain-events/bitcoin/{$this->chain()}/subscriptions/{$slug}"
            : "/blockchain-events/bitcoin/{$this->chain()}/{$slug}";

        // У v1 для confirmed поле називалось callbackURL — так було в старому коді
        $item = [
            'address' => $address,
            'allowDuplicates' => true,
            ($this->isV1() && $confirmed ? 'callbackURL' : 'callbackUrl') => $callbackUrl,
        ];
        if ($confirmed) {
            $item['receiveCallbackOn'] = 3; // після 3 підтверджень
        }
        if ('' !== $this->callbackSecret) {
            $item['callbackSecretKey'] = $this->callbackSecret;
        }

        $data = $this->request('POST', $path, [], ['context' => 'blockchainRadar', 'data' => ['item' => $item]]);
        $result = $data['data']['item'] ?? null;
        if (!\is_array($result) || !isset($result['referenceId'])) {
            throw new ProviderException('У відповіді немає data.item.referenceId');
        }

        return $result;
    }

    public function removeSubscription(string $referenceId): void
    {
        $path = $this->isV1()
            ? "/v2/blockchain-events/bitcoin/{$this->chain()}/subscriptions/".rawurlencode($referenceId)
            : "/blockchain-events/bitcoin/{$this->chain()}/".rawurlencode($referenceId);

        $this->request('DELETE', $path);
    }

    /**
     * Перевіряє підпис вебхука: x-signature = HMAC-SHA256(тіло, CRYPTO_APIS_CALLBACK_SECRET).
     * Без секрету підпис не перевіряється (як у старому проєкті).
     */
    public function isValidCallbackSignature(string $body, ?string $signature): bool
    {
        if ('' === $this->callbackSecret) {
            return true;
        }

        return null !== $signature && hash_equals(hash_hmac('sha256', $body, $this->callbackSecret), strtolower(trim($signature)));
    }

    public function chain(): string
    {
        return 'testnet' === $this->network ? 'testnet' : 'mainnet';
    }

    private function isV1(): bool
    {
        return '1' === trim($this->apiVersion);
    }

    /**
     * @param array<string, scalar> $query
     * @param array<mixed>|null     $json
     *
     * @return array<mixed>
     */
    private function request(string $method, string $path, array $query = [], ?array $json = null): array
    {
        if (!$this->isEnabled()) {
            throw new ProviderException('Crypto APIs вимкнено: не задано CRYPTO_APIS_TOKEN');
        }

        $options = [
            'timeout' => 20,
            'headers' => ['X-API-Key' => $this->token, 'Accept' => 'application/json'],
            'query' => ['context' => 'blockchainRadar'] + $query,
        ];
        if (null !== $json) {
            $options['json'] = $json;
        }

        $status = null;
        try {
            $response = $this->httpClient->request($method, self::BASE.$path, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new ProviderException('Crypto APIs не відповів: '.$e->getMessage(), $status, previous: $e);
        }

        $data = '' === $content ? [] : json_decode($content, true);
        if (!\is_array($data)) {
            throw new ProviderException('Crypto APIs: відповідь не JSON', $status);
        }
        if (isset($data['error']) || $status >= 400) {
            $code = isset($data['error']['code']) ? (string) $data['error']['code'] : null;
            $message = (string) ($data['error']['message'] ?? "HTTP {$status}");

            throw new ProviderException('Crypto APIs: '.$message, $status, $code);
        }

        return $data;
    }
}
