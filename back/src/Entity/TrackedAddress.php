<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Repository\TrackedAddressRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TrackedAddressRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'UNIQ_TRACKED_ADDRESS_CHAIN', fields: ['address', 'chain'])]
#[UniqueEntity(['address', 'chain'], message: 'Ця адреса вже є в обраній мережі.', errorPath: 'address')]
#[ApiResource(
    operations: [
        new GetCollection(
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            parameters: [
                'address' => new QueryParameter(filter: new PartialSearchFilter(), property: 'address'),
            ],
        ),
        new Get(),
        new Post(),
        new Patch(),
        new Delete(),
    ],
    order: ['id' => 'DESC'],
    security: "is_granted('ROLE_ADMIN')",
    collectDenormalizationErrors: true,
)]
class TrackedAddress
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank(message: 'Вкажи адресу.')]
    #[Assert\Length(max: 128, maxMessage: 'Адреса не може бути довшою за {{ limit }} символів.')]
    private ?string $address = null;

    /**
     * Результат перевірки в блокчейні, через API не записується.
     */
    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private bool $valid = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Вибери мережу.')]
    private ?Chain $chain = null;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $createdAt = null;

    /** Коли адресу востаннє опитували в blockchain.info (черга опитування) */
    #[ORM\Column(nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $transactionsCheckedAt = null;

    /** Остання помилка створення підписки Crypto APIs; null — помилок немає */
    #[ORM\Column(type: 'text', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?string $cryptoapisError = null;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = null === $address ? null : trim($address);

        return $this;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function setValid(bool $valid): static
    {
        $this->valid = $valid;

        return $this;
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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getTransactionsCheckedAt(): ?\DateTimeImmutable
    {
        return $this->transactionsCheckedAt;
    }

    public function setTransactionsCheckedAt(?\DateTimeImmutable $transactionsCheckedAt): static
    {
        $this->transactionsCheckedAt = $transactionsCheckedAt;

        return $this;
    }

    public function getCryptoapisError(): ?string
    {
        return $this->cryptoapisError;
    }

    public function setCryptoapisError(?string $cryptoapisError): static
    {
        $this->cryptoapisError = $cryptoapisError;

        return $this;
    }
}
