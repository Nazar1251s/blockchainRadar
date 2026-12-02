<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use App\Repository\ProxyLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Запит через проксі (або напряму, якщо proxy = null). Зберігаємо тиждень.
 */
#[ORM\Entity(repositoryClass: ProxyLogRepository::class)]
#[ORM\Index(name: 'IDX_PROXY_LOG_REQUESTED_AT', fields: ['requestedAt'])]
#[ApiResource(
    operations: [
        new GetCollection(
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            parameters: [
                'proxy' => new QueryParameter(filter: new IriFilter(), property: 'proxy'),
            ],
        ),
    ],
    order: ['id' => 'DESC'],
    security: "is_granted('ROLE_ADMIN')",
)]
class ProxyLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?Proxy $proxy,
        #[ORM\Column(type: 'text')]
        private string $url,
        #[ORM\Column]
        private bool $ok,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $error = null,
        #[ORM\Column(nullable: true)]
        private ?int $statusCode = null,
        #[ORM\Column]
        private \DateTimeImmutable $requestedAt = new \DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProxy(): ?Proxy
    {
        return $this->proxy;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function isOk(): bool
    {
        return $this->ok;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }
}
