<?php

namespace App\Controller;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\CryptoapisSubscription;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;
use App\Provider\Cryptoapis\CryptoapisClient;
use App\Repository\ChainRepository;
use App\Repository\TrackedAddressRepository;
use App\Transaction\Btc;
use App\Transaction\DetectedTransaction;
use App\Transaction\TransactionIngestor;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Вебхук підписок Crypto APIs (/cryptoapis/webhook у старому проєкті).
 * Приймаємо лише вхідні транзакції на наші BTC-адреси. Після прийому завжди 200,
 * щоб провайдер не повторював подію, яку ми свідомо пропустили.
 */
final class CryptoapisWebhookController
{
    public function __construct(
        private readonly CryptoapisClient $client,
        private readonly ChainRepository $chains,
        private readonly TrackedAddressRepository $addresses,
        private readonly TransactionIngestor $ingestor,
        private readonly SystemLogger $logger,
    ) {
    }

    #[Route('/api/webhooks/cryptoapis', name: 'cryptoapis_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $body = $request->getContent();
        if (!$this->client->isValidCallbackSignature($body, $request->headers->get('x-signature'))) {
            return new JsonResponse(['message' => 'Невірний підпис'], 401);
        }

        $payload = json_decode($body, true);
        $data = \is_array($payload) ? ($payload['data'] ?? null) : null;
        if (!\is_array($data) || !\is_array($data['item'] ?? null)) {
            return new JsonResponse(['message' => 'Невірний формат'], 400);
        }

        $result = $this->handle((string) ($data['event'] ?? ''), $data['item'], $payload);
        $this->logger->info(LogChannel::Providers, "Вебхук Crypto APIs: {$result}");

        return new JsonResponse(['result' => $result]);
    }

    /**
     * @param array<mixed> $item
     * @param array<mixed> $payload
     */
    private function handle(string $event, array $item, array $payload): string
    {
        $status = match ($event) {
            CryptoapisSubscription::COINS_UNCONFIRMED => TransactionStatus::Pending,
            CryptoapisSubscription::COINS_CONFIRMED => TransactionStatus::Confirmed,
            default => null,
        };
        if (null === $status) {
            return "подія {$event} пропущена";
        }
        if ('incoming' !== ($item['direction'] ?? null)) {
            return 'не вхідна, пропущена';
        }
        if ('bitcoin' !== ($item['blockchain'] ?? 'bitcoin')) {
            return 'не bitcoin, пропущена';
        }

        $hash = $item['transactionId'] ?? null;
        $amount = $item['amount'] ?? null;
        if (!\is_string($hash) || '' === $hash || !is_numeric($amount)) {
            return 'немає transactionId або amount';
        }

        $chain = $this->chains->findActive(Currency::Bitcoin);
        $tracked = null === $chain ? null : $this->addresses->findOneBy(['chain' => $chain, 'address' => (string) ($item['address'] ?? '')]);
        if (null === $tracked) {
            return 'адреса не відстежується';
        }

        $timestamp = static fn (mixed $t) => is_numeric($t) && $t > 0 ? new \DateTimeImmutable('@'.(int) $t) : null;
        $transaction = $this->ingestor->ingest(new DetectedTransaction(
            trackedAddress: $tracked,
            hash: $hash,
            status: $status,
            amount: Btc::normalize($amount),
            source: TransactionSource::CryptoapisWebhook,
            provider: Provider::Cryptoapis,
            occurredAt: $timestamp($item['firstSeenInMempoolTimestamp'] ?? null),
            confirmedAt: $timestamp($item['minedInBlock']['timestamp'] ?? null),
            payload: $payload,
        ));

        return "транзакція #{$transaction->getId()}";
    }
}
