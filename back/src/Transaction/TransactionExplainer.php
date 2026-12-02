<?php

namespace App\Transaction;

use App\Ai\TextGenerator;
use App\Dto\TransactionExplanation;
use App\Entity\Transaction;
use App\Entity\TransactionRate;
use App\Provider\Blockchain\BlockchainTx;
use App\Provider\ProviderException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Пояснення транзакції людською мовою для картки в адмінці.
 * Кешується за вмістом даних: повторне відкриття не платне, а зміна статусу чи курсів дає нове пояснення.
 */
class TransactionExplainer
{
    private const int CACHE_TTL = 86400;

    /** Скільки елементів списку (входи, виходи) лишати в payload: решта — лише кількість */
    private const int PAYLOAD_LIST_ITEMS = 10;

    /** Рядки, довші за це (witness, scripts, сирий hex), для пояснення не потрібні */
    private const int PAYLOAD_STRING_CHARS = 120;

    /** Запас для контексту локальної моделі: payload транзакції на сотні входів сягає 130 КБ */
    private const int PAYLOAD_MAX_CHARS = 12000;

    private const string SYSTEM = <<<'TXT'
        Ти допомагаєш адміністратору сервісу, що відстежує надходження Bitcoin на його адреси.
        Тобі дають JSON однієї транзакції. Поясни українською, що з нею відбувається і чи є привід для уваги.

        Що означають поля:
        - status: pending — чекає підтвердження в блокчейні, confirmed — підтверджена, invalid — визнана невалідною.
        - valid / validMessage: результат перевірки сервісом; validMessage — причина.
        - source: яким каналом виявлено (blockchain_poll — опитування адрес, blockchain_socket — mempool через websocket,
          blockchain_hash — перевірка за хешем, cryptoapis_webhook — вебхук Crypto APIs, manual — вручну).
        - fromAddress: адреса відправника. Значення "mixer" — це НЕ міксер-сервіс, а службова позначка:
          у транзакції кілька адрес-відправників, тому одну назвати не можна (див. multipleSenders). Це звичайна ситуація.
        - pending / confirmed: дані на момент виявлення і на момент підтвердження (час, сума в BTC, комісія).
        - rates: курси BTC/USD від різних провайдерів на кожному етапі; помітна розбіжність між ними — привід перевірити.
        - statusCheckCount / nextStatusCheckAt: скільки разів перевіряли статус і коли наступна перевірка.
        - messageHistory: журнал подій сервісу щодо цієї транзакції.
        - providerPayload: дані від провайдера, скорочені: довгі списки обрізано (є "…" з кількістю), довгі hex-рядки прибрано.

        Правила:
        - Спирайся лише на дані з JSON. Не вигадуй фактів; якщо чогось бракує, так і скажи.
        - 3–6 речень простим текстом, без заголовків і таблиць. Суми — з одиницями (BTC, USD).
        - Якщо є що зробити адміністратору (зачекати, перевірити вручну, підтвердити), додай це останнім реченням.
        TXT;

    public function __construct(
        private readonly TextGenerator $generator,
        #[Autowire(service: 'cache.app')]
        private readonly CacheInterface $cache,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->generator->isEnabled();
    }

    /**
     * @throws ProviderException
     */
    public function explain(Transaction $transaction): TransactionExplanation
    {
        $context = json_encode($this->context($transaction), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        $key = 'transaction_explanation.'.$transaction->getId().'.'.sha1(self::SYSTEM.$context);

        return $this->cache->get($key, function (ItemInterface $item) use ($context): TransactionExplanation {
            $item->expiresAfter(self::CACHE_TTL);

            return new TransactionExplanation(
                $this->generator->generate(self::SYSTEM, $context),
                new \DateTimeImmutable(),
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Transaction $transaction): array
    {
        $date = static fn (?\DateTimeImmutable $at): ?string => $at?->format(\DATE_ATOM);

        return [
            'hash' => $transaction->getHash(),
            'symbol' => $transaction->getSymbol(),
            'address' => $transaction->getAddress(),
            'fromAddress' => $transaction->getFromAddress(),
            'multipleSenders' => BlockchainTx::MIXER === $transaction->getFromAddress(),
            'source' => $transaction->getSource()->value,
            'provider' => $transaction->getProvider()?->value,
            'status' => $transaction->getStatus()->value,
            'statusUpdatedAt' => $date($transaction->getStatusUpdatedAt()),
            'manuallyConfirmed' => $transaction->isManuallyConfirmed(),
            'valid' => $transaction->isValid(),
            'validMessage' => $transaction->getValidMessage(),
            'createdAt' => $date($transaction->getCreatedAt()),
            'pending' => [
                'occurredAt' => $date($transaction->getOccurredAt()),
                'amount' => $transaction->getAmount(),
                'fee' => $transaction->getFee(),
            ],
            'confirmed' => [
                'confirmedAt' => $date($transaction->getConfirmedAt()),
                'amount' => $transaction->getConfirmedAmount(),
                'fee' => $transaction->getConfirmedFee(),
            ],
            'statusCheckCount' => $transaction->getStatusCheckCount(),
            'nextStatusCheckAt' => $date($transaction->getNextStatusCheckAt()),
            'rates' => array_values(array_map(static fn (TransactionRate $rate): array => [
                'provider' => $rate->getProvider()->value,
                'stage' => $rate->getStage()->value,
                'rateUsd' => $rate->getRateUsd(),
                'rateAt' => $date($rate->getRateAt()),
                'amountUsd' => $rate->getAmountUsd(),
                'feeUsd' => $rate->getFeeUsd(),
            ], $transaction->getRates()->toArray())),
            'messageHistory' => $transaction->getMessageHistory(),
            'providerPayload' => $this->compactPayload($transaction->getProviderPayload()),
        ];
    }

    /**
     * Скорочує сирий payload, щоб він вліз у контекст моделі й не топив корисні поля в шумі.
     */
    private function compactPayload(mixed $payload): mixed
    {
        $compact = $this->compact($payload);
        $json = json_encode($compact, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        return \strlen($json) > self::PAYLOAD_MAX_CHARS
            ? mb_strcut($json, 0, self::PAYLOAD_MAX_CHARS).'… (обрізано)'
            : $compact;
    }

    private function compact(mixed $value): mixed
    {
        if (\is_string($value) && \strlen($value) > self::PAYLOAD_STRING_CHARS) {
            return '…('.\strlen($value).' символів)';
        }
        if (!\is_array($value)) {
            return $value;
        }

        $result = [];
        foreach (\array_slice($value, 0, array_is_list($value) ? self::PAYLOAD_LIST_ITEMS : null, true) as $key => $item) {
            $result[$key] = $this->compact($item);
        }
        if (array_is_list($value) && \count($value) > self::PAYLOAD_LIST_ITEMS) {
            $result[] = '…ще '.(\count($value) - self::PAYLOAD_LIST_ITEMS).' з '.\count($value);
        }

        return $result;
    }
}
