<?php

namespace App\Entity;

use App\Enum\Provider;
use App\Enum\TransactionStage;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Курс від одного провайдера на одному етапі транзакції (pending або confirmed).
 * Окремого API немає: курси віддаються всередині транзакції.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'UNIQ_TRANSACTION_RATE', fields: ['transaction', 'provider', 'stage'])]
class TransactionRate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'rates')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Ignore]
    private ?Transaction $transaction = null;

    #[ORM\Column(length: 32, enumType: Provider::class)]
    #[Groups(['transaction:item'])]
    private Provider $provider;

    #[ORM\Column(length: 16, enumType: TransactionStage::class)]
    #[Groups(['transaction:item'])]
    private TransactionStage $stage;

    /** Курс монети в доларах */
    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $rateUsd = null;

    /** Час, на який провайдер дав курс */
    #[ORM\Column(nullable: true)]
    #[Groups(['transaction:item'])]
    private ?\DateTimeImmutable $rateAt = null;

    /** Сума транзакції в доларах */
    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $amountUsd = null;

    /** Комісія в доларах */
    #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18, nullable: true)]
    #[Groups(['transaction:item'])]
    private ?string $feeUsd = null;

    public function __construct(Provider $provider, TransactionStage $stage)
    {
        $this->provider = $provider;
        $this->stage = $stage;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    public function setTransaction(?Transaction $transaction): static
    {
        $this->transaction = $transaction;

        return $this;
    }

    public function getProvider(): Provider
    {
        return $this->provider;
    }

    public function getStage(): TransactionStage
    {
        return $this->stage;
    }

    public function getRateUsd(): ?string
    {
        return $this->rateUsd;
    }

    public function setRateUsd(?string $rateUsd): static
    {
        $this->rateUsd = $rateUsd;

        return $this;
    }

    public function getRateAt(): ?\DateTimeImmutable
    {
        return $this->rateAt;
    }

    public function setRateAt(?\DateTimeImmutable $rateAt): static
    {
        $this->rateAt = $rateAt;

        return $this;
    }

    public function getAmountUsd(): ?string
    {
        return $this->amountUsd;
    }

    public function setAmountUsd(?string $amountUsd): static
    {
        $this->amountUsd = $amountUsd;

        return $this;
    }

    public function getFeeUsd(): ?string
    {
        return $this->feeUsd;
    }

    public function setFeeUsd(?string $feeUsd): static
    {
        $this->feeUsd = $feeUsd;

        return $this;
    }
}
