<?php

namespace App\Transaction;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\Price;
use App\Entity\Transaction;
use App\Enum\Provider;
use App\Enum\TransactionStage;
use App\Provider\Blockchain\BlockchainInfoClient;
use App\Provider\Blockchain\BlockchainTx;
use App\Provider\Blockchair\BlockchairClient;
use App\Provider\Cryptoapis\CryptoapisClient;
use App\Provider\ProviderException;
use App\Repository\PriceRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Курси, суми в доларах, комісія й відправник для етапу транзакції (як setTransactionData у старому
 * TransactionService):
 * - blockchain — курс з таблиці price, найближчий до часу етапу (±1, ±3, ±6 хв), інакше поточний ticker;
 * - blockchair — поточний ринковий курс;
 * - cryptoapis — курс на час етапу, комісія й відправник (якщо задано CRYPTO_APIS_TOKEN).
 */
class TransactionEnricher
{
    /** Скільки чекати, поки хоч один провайдер дасть курс, перш ніж здатися */
    private const string GIVE_UP_AFTER = '-1 hour';
    /** Поточні курси кешуємо в межах запуску, щоб не смикати API на кожну транзакцію */
    private const int LIVE_PRICE_TTL = 60;

    /** @var array<string, array{string, int}> */
    private array $livePrices = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TransactionRepository $transactions,
        private readonly PriceRepository $prices,
        private readonly BlockchainInfoClient $blockchain,
        private readonly BlockchairClient $blockchair,
        private readonly CryptoapisClient $cryptoapis,
        private readonly SystemLogger $logger,
    ) {
    }

    /**
     * Збагачує транзакції, яким це ще потрібно. Повертає кількість оброблених.
     */
    public function enrichPending(int $limit = 20): int
    {
        $count = 0;
        foreach ([TransactionStage::Pending, TransactionStage::Confirmed] as $stage) {
            foreach ($this->transactions->findToEnrich($stage, $limit) as $transaction) {
                $this->enrich($transaction, $stage);
                $this->entityManager->flush();
                ++$count;
            }
        }

        return $count;
    }

    public function enrich(Transaction $transaction, TransactionStage $stage): void
    {
        [$at, $amount] = $transaction->stageData($stage);
        $at ??= $transaction->getCreatedAt() ?? new \DateTimeImmutable();

        // Crypto APIs — платний запит, тож лише коли бракує комісії чи відправника
        $fee = TransactionStage::Pending === $stage
            ? $transaction->getFee()
            : $transaction->getConfirmedFee() ?? $transaction->getFee();
        $needFrom = \in_array($transaction->getFromAddress(), [null, BlockchainTx::MIXER], true);
        if (null === $fee || $needFrom) {
            $details = $this->cryptoapisDetails($transaction);
            $fee ??= $details['fee'];
            if ($needFrom && null !== $details['from']) {
                $transaction->setFromAddress($details['from']);
            }
        }
        if (TransactionStage::Pending === $stage) {
            $transaction->setFee($fee);
        } else {
            $transaction->setConfirmedFee($fee);
        }

        $errors = [];
        $got = 0;
        foreach ($this->rateSources($at) as $provider => $source) {
            try {
                [$rate, $rateAt] = $source();
            } catch (ProviderException $e) {
                $errors[] = "{$provider}: {$e->getMessage()}";
                continue;
            }
            $transaction->rate(Provider::from($provider), $stage)
                ->setRateUsd($rate)
                ->setRateAt($rateAt)
                ->setAmountUsd(Btc::usd($amount, $rate))
                ->setFeeUsd(Btc::usd($fee, $rate));
            ++$got;
        }

        $giveUp = ($transaction->getCreatedAt() ?? new \DateTimeImmutable()) < new \DateTimeImmutable(self::GIVE_UP_AFTER);
        if (0 === $got && !$giveUp) {
            $this->logger->warning(LogChannel::Providers, \sprintf('Транзакція #%d: курсів поки немає (%s), спробую пізніше', $transaction->getId(), implode('; ', $errors)));

            return;
        }

        if ($errors) {
            $transaction->addMessages([[
                'at' => new \DateTimeImmutable()->format(\DATE_ATOM),
                'text' => 'Не вдалося отримати курс: '.implode('; ', $errors),
                'source' => 'enrich',
            ]]);
        }
        $transaction->markEnriched($stage);
    }

    /**
     * @return array<string, callable(): array{string, \DateTimeImmutable}>
     */
    private function rateSources(\DateTimeImmutable $at): array
    {
        $sources = [
            Provider::Blockchain->value => function () use ($at): array {
                foreach ([1, 3, 6] as $minutes) {
                    $price = $this->prices->findNearest(Price::BTC_USD, $at, $minutes);
                    if (null !== $price) {
                        return [$price->getPrice(), $price->getAt()];
                    }
                }

                // Курсу в таблиці немає (воркер не працював): поточний з того ж ticker
                return $this->live('blockchain', fn () => $this->blockchain->tickerUsd());
            },
            Provider::Blockchair->value => fn (): array => $this->live('blockchair', fn () => $this->blockchair->marketPriceUsd()),
        ];
        if ($this->cryptoapis->isEnabled()) {
            $sources[Provider::Cryptoapis->value] = fn (): array => [$this->cryptoapis->exchangeRateUsd($at), $at];
        }

        return $sources;
    }

    /**
     * @param callable(): string $fetch
     *
     * @return array{string, \DateTimeImmutable}
     */
    private function live(string $key, callable $fetch): array
    {
        $cached = $this->livePrices[$key] ?? null;
        if (null === $cached || $cached[1] < time() - self::LIVE_PRICE_TTL) {
            $cached = $this->livePrices[$key] = [$fetch(), time()];
        }

        return [$cached[0], new \DateTimeImmutable('@'.$cached[1])];
    }

    /**
     * Комісія й відправник з Crypto APIs (setFeeWithCryptoapi / setFromAddressWithCryptoapi у старому коді).
     *
     * @return array{fee: ?string, from: ?string}
     */
    private function cryptoapisDetails(Transaction $transaction): array
    {
        $result = ['fee' => null, 'from' => null];
        if (!$this->cryptoapis->isEnabled()) {
            return $result;
        }

        try {
            $item = $this->cryptoapis->transaction((string) $transaction->getHash());
        } catch (ProviderException $e) {
            $this->logger->warning(LogChannel::Providers, "Crypto APIs: дані транзакції {$transaction->getHash()} не отримано: {$e->getMessage()}");

            return $result;
        }

        if (isset($item['fee']['amount']) && is_numeric($item['fee']['amount'])) {
            $result['fee'] = Btc::normalize($item['fee']['amount']);
        }

        $senders = [];
        foreach ($item['senders'] ?? [] as $sender) {
            if (isset($sender['address']) && \is_string($sender['address'])) {
                $senders[$sender['address']] = true;
            }
        }
        $senders = array_keys($senders);
        $result['from'] = match (\count($senders)) {
            0 => null,
            1 => $senders[0],
            default => BlockchainTx::MIXER,
        };

        return $result;
    }
}
