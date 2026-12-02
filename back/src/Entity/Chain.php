<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use App\Enum\Currency;
use App\Repository\ChainRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Мережі задаються в enum App\Enum\Currency, рядки створює команда app:chains:sync.
 * Через API можна лише вмикати/вимикати мережу.
 */
#[ORM\Entity(repositoryClass: ChainRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_CHAIN_CURRENCY', fields: ['currency'])]
#[ApiResource(
    operations: [new GetCollection(), new Get(), new Patch()],
    order: ['id' => 'ASC'],
    security: "is_granted('ROLE_ADMIN')",
    collectDenormalizationErrors: true,
)]
class Chain
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(length: 32, enumType: Currency::class)]
    #[ApiProperty(writable: false)]
    private ?Currency $currency = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getCurrency(): ?Currency
    {
        return $this->currency;
    }

    public function setCurrency(?Currency $currency): static
    {
        $this->currency = $currency;

        return $this;
    }
}
