<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Dto\TransactionExplanation;
use App\Enum\Provider;
use App\Enum\TransactionStage;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;
use App\Repository\TransactionRepository;
use App\State\ConfirmTransactionProcessor;
use App\State\ExplainTransactionProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Надходження на одну з наших відстежуваних адрес: рядок на пару (хеш, адреса),
 * бо одна транзакція в блокчейні може платити на кілька наших адрес різні суми.
 * Через API лише читання, ручне підтвердження (POST /api/transactions/{id}/confirm)
 * і AI-пояснення (POST /api/transactions/{id}/explain).
 */
#[ORM\Entity(repositoryClass: TransactionRepository::class)]
#[ORM\Table(name: 'blockchain_transaction')]
#[ORM\UniqueConstraint(name: 'UNIQ_TRANSACTION_CHAIN_HASH_ADDRESS', fields: ['chain', 'hash', 'address'])]
#[ORM\Index(name: 'IDX_TRANSACTION_STATUS_CHECK', fields: ['status', 'nextStatusCheckAt'])]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(
            normalizationContext: ['groups' => ['transaction:list']],
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            parameters: [
                'status' => new QueryParameter(filter: new ExactFilter(), property: 'status'),
                'hash' => new QueryParameter(filter: new PartialSearchFilter(), property: 'hash'),
                'address' => new QueryParameter(filter: new PartialSearchFilter(), property: 'address'),
                'trackedAddress' => new QueryParameter(filter: new IriFilter(), property: 'trackedAddress'),
                'valid' => new QueryParameter(filter: new BooleanFilter(), property: 'valid'),
                'source' => new QueryParameter(filter: new ExactFilter(), property: 'source'),
            ],
        ),
        new Get(normalizationContext: ['groups' => ['transaction:list', 'transaction:item']]),
        new Post(
            uriTemplate: '/transactions/{id}/confirm',
            status: 200,
            normalizationContext: ['groups' => ['transaction:list', 'transaction:item']],
            input: false,
            read: true,
            deserialize: false,
            validate: false,
            processor: ConfirmTransactionProcessor::class,
        ),
        new Post(
            uriTemplate: '/transactions/{id}/explain',
            status: 200,
            input: false,
            output: TransactionExplanation::class,
            read: true,
            deserialize: false,
            validate: false,
            write: true,
            processor: ExplainTransactionProcessor::class,
        ),
    ],
    order: ['id' => 'DESC'],
    security: "is_granted('ROLE_ADMIN')",
)]
class Transaction
{
    /** Через скільки після виявлення вперше перевіряти статус у блокчейні */
    public const string FIRST_STATUS_CHECK_DELAY = '+20 minutes';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['transaction:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Groups(['transaction:list'])]
    private ?Chain $chain = null;

    #[ORM\Column(length: 128)]
    #[Groups(['transaction:list'])]
    private ?string $hash = null;

    /** Адреса отримувача (наша відстежувана адреса) */
    #[ORM\Column(length: 128)]
    #[Groups(['transaction:list'])]
    private ?string $address = null;

    /** Адреса відправника */
    #[ORM\Column(length: 128, nullable: true)]
    #[Groups(['transaction:list'])]
    private ?string $fromAddress = null;

    /** Наша відстежувана адреса, на яку прийшли кошти */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Groups(['transaction:list'])]
    private ?TrackedAddress $trackedAddress = null;

    /** Яким каналом виявили */
    #[ORM\Column(length: 32, enumType: TransactionSource::class)]
    #[Groups(['transaction:list'])]
    private TransactionSource $source = TransactionSource::Manual;

    /** Провайдер, від якого прийшла транзакція */
    #[ORM\Column(length: 32, nullable: true, enumType: Provider::class)]
    #[Groups(['transaction:item'])]
    private ?Provider $provider = null;

    /** Сира відповідь провайдера */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?array $providerPayload = null;

    #[ORM\Column(length: 16, enumType: TransactionStatus::class)]
    #[Groups(['transaction:list'])]
    private TransactionStatus $status = TransactionStatus::Pending;

    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $statusUpdatedAt = null;

    /** Результат перевірки транзакції; null — ще не перевіряли */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:list'])]
    private ?bool $valid = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['transaction:list'])]
    private ?string $validMessage = null;

    /** Коли наступного разу перевіряти статус у блокчейні */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $nextStatusCheckAt = null;

    /** Скільки разів уже перевіряли статус */
    #[ORM\Column]
    #[Groups(['transaction:item'])]
    private int $statusCheckCount = 0;

    /**
     * Повідомлення для користувача, накопичуються.
     *
     * @var list<mixed>
     */
    #[ORM\Column]
    #[Groups(['transaction:item'])]
    private array $messageHistory = [];

    // Етап pending: дані на момент виявлення

    /** Час транзакції в блокчейні */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:list'])]
    private ?\DateTimeImmutable $occurredAt = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:list'])]
    private ?string $amount = null;

    /** Комісія мережі в монеті */
    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $fee = null;

    // Етап confirmed: дані після підтвердження в блокчейні

    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $confirmedAmount = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $confirmedFee = null;

    /** Підтверджено адміном вручну, а не перевіркою блокчейну */
    #[ORM\Column]
    #[Groups(['transaction:list'])]
    private bool $manuallyConfirmed = false;

    /** Коли підтягнуто курси, комісію й відправника для етапу виявлення */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $pendingEnrichedAt = null;

    /** Те саме для етапу підтвердження */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $confirmedEnrichedAt = null;

    /**
     * @var Collection<int, TransactionRate>
     */
    #[ORM\OneToMany(targetEntity: TransactionRate::class, mappedBy: 'transaction', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['stage' => 'ASC', 'provider' => 'ASC'])]
    #[Groups(['transaction:item'])]
    private Collection $rates;

    /** Коли транзакцію виявили */
    #[ORM\Column]
    #[Groups(['transaction:list'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->rates = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        // Статус у блокчейні перевіряємо лише для тих, що чекають підтвердження
        if (TransactionStatus::Pending === $this->status) {
            $this->nextStatusCheckAt ??= $this->createdAt->modify(self::FIRST_STATUS_CHECK_DELAY);
        }
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function canBeConfirmedManually(): bool
    {
        return TransactionStatus::Confirmed !== $this->status;
    }

    /**
     * Адмін підтвердив транзакцію вручну: далі статус у блокчейні не перевіряємо.
     */
    public function confirmManually(): static
    {
        if (!$this->canBeConfirmedManually()) {
            throw new \LogicException('Транзакцію вже підтверджено.');
        }

        $this->manuallyConfirmed = true;
        $this->nextStatusCheckAt = null;

        return $this->setStatus(TransactionStatus::Confirmed);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChain(): ?Chain
    {
        return $this->chain;
    }

    public function setChain(?Chain $chain): static
    {
        $this->chain = $chain;

        return $this;
    }

    public function getHash(): ?string
    {
        return $this->hash;
    }

    public function setHash(?string $hash): static
    {
        $this->hash = $hash;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getFromAddress(): ?string
    {
        return $this->fromAddress;
    }

    public function setFromAddress(?string $fromAddress): static
    {
        $this->fromAddress = $fromAddress;

        return $this;
    }

    public function getTrackedAddress(): ?TrackedAddress
    {
        return $this->trackedAddress;
    }

    /**
     * Також підставляє мережу й адресу з відстежуваної адреси.
     */
    public function setTrackedAddress(?TrackedAddress $trackedAddress): static
    {
        $this->trackedAddress = $trackedAddress;
        if (null !== $trackedAddress) {
            $this->chain = $trackedAddress->getChain();
            $this->address = $trackedAddress->getAddress();
        }

        return $this;
    }

    public function getSource(): TransactionSource
    {
        return $this->source;
    }

    public function setSource(TransactionSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function markEnriched(TransactionStage $stage, \DateTimeImmutable $at = new \DateTimeImmutable()): static
    {
        if (TransactionStage::Pending === $stage) {
            $this->pendingEnrichedAt = $at;
        } else {
            $this->confirmedEnrichedAt = $at;
        }

        return $this;
    }

    /**
     * Час і сума етапу: для pending — момент у блокчейні та сума при виявленні, для confirmed — при підтвердженні.
     *
     * @return array{?\DateTimeImmutable, ?string}
     */
    public function stageData(TransactionStage $stage): array
    {
        return TransactionStage::Pending === $stage
            ? [$this->occurredAt, $this->amount]
            : [$this->confirmedAt, $this->confirmedAmount ?? $this->amount];
    }

    public function getPendingEnrichedAt(): ?\DateTimeImmutable
    {
        return $this->pendingEnrichedAt;
    }

    public function getConfirmedEnrichedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedEnrichedAt;
    }

    /** Тікер з мережі, наприклад BTC */
    #[Groups(['transaction:list'])]
    public function getSymbol(): ?string
    {
        return $this->chain?->getCurrency()?->symbol();
    }

    public function getProvider(): ?Provider
    {
        return $this->provider;
    }

    public function setProvider(?Provider $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function getProviderPayload(): ?array
    {
        return $this->providerPayload;
    }

    public function setProviderPayload(?array $providerPayload): static
    {
        $this->providerPayload = $providerPayload;

        return $this;
    }

    public function getStatus(): TransactionStatus
    {
        return $this->status;
    }

    public function setStatus(TransactionStatus $status): static
    {
        if ($status !== $this->status) {
            $this->status = $status;
            $this->statusUpdatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getStatusUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->statusUpdatedAt;
    }

    public function isValid(): ?bool
    {
        return $this->valid;
    }

    public function setValid(?bool $valid): static
    {
        $this->valid = $valid;

        return $this;
    }

    public function getValidMessage(): ?string
    {
        return $this->validMessage;
    }

    public function setValidMessage(?string $validMessage): static
    {
        $this->validMessage = $validMessage;

        return $this;
    }

    public function getNextStatusCheckAt(): ?\DateTimeImmutable
    {
        return $this->nextStatusCheckAt;
    }

    public function setNextStatusCheckAt(?\DateTimeImmutable $nextStatusCheckAt): static
    {
        $this->nextStatusCheckAt = $nextStatusCheckAt;

        return $this;
    }

    public function getStatusCheckCount(): int
    {
        return $this->statusCheckCount;
    }

    public function incrementStatusCheckCount(): static
    {
        ++$this->statusCheckCount;

        return $this;
    }

    /**
     * @return list<mixed>
     */
    public function getMessageHistory(): array
    {
        return $this->messageHistory;
    }

    /**
     * Дописує повідомлення в кінець історії.
     *
     * @param list<mixed> $messages
     */
    public function addMessages(array $messages): static
    {
        $this->messageHistory = [...$this->messageHistory, ...$messages];

        return $this;
    }

    public function getOccurredAt(): ?\DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function setOccurredAt(?\DateTimeImmutable $occurredAt): static
    {
        $this->occurredAt = $occurredAt;

        return $this;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(?string $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getFee(): ?string
    {
        return $this->fee;
    }

    public function setFee(?string $fee): static
    {
        $this->fee = $fee;

        return $this;
    }

    public function getConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function setConfirmedAt(?\DateTimeImmutable $confirmedAt): static
    {
        $this->confirmedAt = $confirmedAt;

        return $this;
    }

    public function getConfirmedAmount(): ?string
    {
        return $this->confirmedAmount;
    }

    public function setConfirmedAmount(?string $confirmedAmount): static
    {
        $this->confirmedAmount = $confirmedAmount;

        return $this;
    }

    public function getConfirmedFee(): ?string
    {
        return $this->confirmedFee;
    }

    public function setConfirmedFee(?string $confirmedFee): static
    {
        $this->confirmedFee = $confirmedFee;

        return $this;
    }

    public function isManuallyConfirmed(): bool
    {
        return $this->manuallyConfirmed;
    }

    /**
     * @return Collection<int, TransactionRate>
     */
    public function getRates(): Collection
    {
        return $this->rates;
    }

    /**
     * Курс провайдера на етапі; створює запис, якщо його ще немає.
     */
    public function rate(Provider $provider, TransactionStage $stage): TransactionRate
    {
        foreach ($this->rates as $rate) {
            if ($rate->getProvider() === $provider && $rate->getStage() === $stage) {
                return $rate;
            }
        }

        $rate = new TransactionRate($provider, $stage)->setTransaction($this);
        $this->rates->add($rate);

        return $rate;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
