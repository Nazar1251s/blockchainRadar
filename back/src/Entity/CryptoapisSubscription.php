<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\CryptoapisSubscriptionRepository;
use App\State\RemoveCryptoapisSubscriptionProcessor;
use Doctrine\ORM\Mapping as ORM;

/**
 * Підписка Crypto APIs на події адреси: провайдер шле вебхук, коли на адресу приходить транзакція.
 * Створює й прибирає їх команда app:cryptoapis:sync; видалення через API прибирає підписку й у провайдера.
 */
#[ORM\Entity(repositoryClass: CryptoapisSubscriptionRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_CRYPTOAPIS_SUBSCRIPTION_REFERENCE', fields: ['referenceId'])]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(paginationClientItemsPerPage: true, paginationMaximumItemsPerPage: 100),
        new Delete(processor: RemoveCryptoapisSubscriptionProcessor::class),
    ],
    order: ['id' => 'DESC'],
    security: "is_granted('ROLE_ADMIN')",
)]
class CryptoapisSubscription
{
    public const string COINS_CONFIRMED = 'ADDRESS_COINS_TRANSACTION_CONFIRMED';
    public const string COINS_UNCONFIRMED = 'ADDRESS_COINS_TRANSACTION_UNCONFIRMED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** null — адресу видалили, підписку треба прибрати в провайдера */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?TrackedAddress $trackedAddress = null;

    #[ORM\Column(length: 128)]
    private string $address;

    #[ORM\Column(length: 64)]
    private string $eventType;

    /** Ідентифікатор підписки в Crypto APIs */
    #[ORM\Column(length: 128)]
    private string $referenceId;

    #[ORM\Column(type: 'text')]
    private string $callbackUrl;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct(TrackedAddress $trackedAddress, string $eventType, string $referenceId, string $callbackUrl, bool $active = true)
    {
        $this->trackedAddress = $trackedAddress;
        $this->address = (string) $trackedAddress->getAddress();
        $this->eventType = $eventType;
        $this->referenceId = $referenceId;
        $this->callbackUrl = $callbackUrl;
        $this->active = $active;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrackedAddress(): ?TrackedAddress
    {
        return $this->trackedAddress;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getReferenceId(): string
    {
        return $this->referenceId;
    }

    public function getCallbackUrl(): string
    {
        return $this->callbackUrl;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}
