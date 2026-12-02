<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\Enum\LogChannel;
use App\Enum\LogLevel;
use App\Repository\SystemLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Системний лог: помилки й успішні дії (вхід, зміни в адмінці, транзакції, збої провайдерів і команд).
 * Пише App\Log\SystemLogger, зберігається 30 днів. Через API лише читання.
 */
#[ORM\Entity(repositoryClass: SystemLogRepository::class)]
#[ORM\Index(name: 'IDX_SYSTEM_LOG_CREATED_AT', fields: ['createdAt'])]
#[ORM\Index(name: 'IDX_SYSTEM_LOG_LEVEL', fields: ['level'])]
#[ORM\Index(name: 'IDX_SYSTEM_LOG_CHANNEL', fields: ['channel'])]
#[ApiResource(
    operations: [
        new GetCollection(
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            parameters: [
                'level' => new QueryParameter(filter: new ExactFilter(), property: 'level'),
                'channel' => new QueryParameter(filter: new ExactFilter(), property: 'channel'),
                'message' => new QueryParameter(filter: new PartialSearchFilter(), property: 'message'),
                'userEmail' => new QueryParameter(filter: new PartialSearchFilter(), property: 'userEmail'),
                'createdAt' => new QueryParameter(filter: new DateFilter(), property: 'createdAt'),
            ],
        ),
    ],
    order: ['createdAt' => 'DESC', 'id' => 'DESC'],
    security: "is_granted('ROLE_ADMIN')",
)]
class SystemLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 16, enumType: LogLevel::class)]
        private LogLevel $level,
        #[ORM\Column(length: 32, enumType: LogChannel::class)]
        private LogChannel $channel,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        /** @var array<string, mixed>|null */
        #[ORM\Column(nullable: true)]
        private ?array $context = null,
        /** Хто виконав дію; null — система (розклад, вебхук) */
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $userEmail = null,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip = null,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLevel(): LogLevel
    {
        return $this->level;
    }

    public function getChannel(): LogChannel
    {
        return $this->channel;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getContext(): ?array
    {
        return $this->context;
    }

    public function getUserEmail(): ?string
    {
        return $this->userEmail;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
