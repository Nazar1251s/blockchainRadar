<?php

namespace App\Entity;

use App\Repository\PriceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Курс з blockchain.info/ticker, який збираємо кожні 20 с, щоб знати курс на момент транзакції.
 * Зберігаємо тиждень.
 */
#[ORM\Entity(repositoryClass: PriceRepository::class)]
#[ORM\Index(name: 'IDX_PRICE_SYMBOL_AT', fields: ['symbol', 'at'])]
class Price
{
    public const string BTC_USD = 'BTC-USD';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 16)]
        private string $symbol,
        #[ORM\Column(type: Types::DECIMAL, precision: 36, scale: 18)]
        private string $price,
        #[ORM\Column]
        private \DateTimeImmutable $at,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSymbol(): string
    {
        return $this->symbol;
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function getAt(): \DateTimeImmutable
    {
        return $this->at;
    }
}
