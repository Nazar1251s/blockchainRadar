<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Enum\ProxyType;
use App\Repository\ProxyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Проксі для запитів до blockchain.info і blockchair (у них жорсткі ліміти на IP).
 * Якщо активних проксі немає, запити йдуть напряму.
 */
#[ORM\Entity(repositoryClass: ProxyRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_PROXY_HOST_PORT', fields: ['host', 'port'])]
#[UniqueEntity(['host', 'port'], message: 'Такий проксі вже є.', errorPath: 'host')]
#[ApiResource(
    operations: [new GetCollection(paginationEnabled: false), new Get(), new Post(), new Patch(), new Delete()],
    order: ['id' => 'ASC'],
    security: "is_granted('ROLE_ADMIN')",
    collectDenormalizationErrors: true,
)]
class Proxy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Вкажи адресу проксі.')]
    #[Assert\Length(max: 255)]
    private ?string $host = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Вкажи порт.')]
    #[Assert\Range(notInRangeMessage: 'Порт має бути від {{ min }} до {{ max }}.', min: 1, max: 65535)]
    private ?int $port = null;

    #[ORM\Column(length: 16, enumType: ProxyType::class)]
    #[Assert\NotNull(message: 'Вибери протокол.')]
    private ?ProxyType $type = ProxyType::Http;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $login = null;

    /** Лише запис: через API пароль не віддається */
    #[ORM\Column(length: 255, nullable: true)]
    #[ApiProperty(readable: false)]
    #[Assert\Length(max: 255)]
    private ?string $password = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $lastRequestAt = null;

    #[ORM\Column(nullable: true)]
    #[ApiProperty(writable: false)]
    private ?bool $lastRequestOk = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?string $lastError = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getHost(): ?string
    {
        return $this->host;
    }

    public function setHost(?string $host): static
    {
        $this->host = null === $host ? null : trim($host);

        return $this;
    }

    public function getPort(): ?int
    {
        return $this->port;
    }

    public function setPort(?int $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function getType(): ?ProxyType
    {
        return $this->type;
    }

    public function setType(?ProxyType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getLogin(): ?string
    {
        return $this->login;
    }

    public function setLogin(?string $login): static
    {
        $this->login = '' === $login ? null : $login;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** Порожній рядок або null при зміні — пароль не чіпаємо (він не віддається на фронт) */
    public function setPassword(?string $password): static
    {
        if (null !== $password && '' !== $password) {
            $this->password = $password;
        }

        return $this;
    }

    /** Чи заданий пароль (щоб адмінка знала, не показуючи його). Не hasPassword: PropertyInfo вважав би це читанням password */
    public function isPasswordSet(): bool
    {
        return null !== $this->password;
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

    public function getLastRequestAt(): ?\DateTimeImmutable
    {
        return $this->lastRequestAt;
    }

    public function getLastRequestOk(): ?bool
    {
        return $this->lastRequestOk;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function recordRequest(bool $ok, ?string $error, \DateTimeImmutable $at = new \DateTimeImmutable()): static
    {
        $this->lastRequestAt = $at;
        $this->lastRequestOk = $ok;
        $this->lastError = $error;

        return $this;
    }

    /** Рядок для curl/HttpClient: http://login:password@host:port */
    public function toUrl(): string
    {
        $auth = null === $this->login ? '' : rawurlencode($this->login).':'.rawurlencode((string) $this->password).'@';

        return \sprintf('%s://%s%s:%d', $this->type?->value ?? 'http', $auth, $this->host, $this->port);
    }
}
