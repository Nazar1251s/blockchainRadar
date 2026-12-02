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
use App\Enum\WhiteListType;
use App\Repository\WhiteListRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: WhiteListRepository::class)]
#[ORM\Table(name: 'white_list')]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            parameters: [
                'ip' => new QueryParameter(filter: new PartialSearchFilter(), property: 'ip'),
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
class WhiteList
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Одна IP-адреса (IPv4 чи IPv6) або діапазон у форматі CIDR.
     */
    #[ORM\Column(length: 64)]
    #[Assert\NotBlank(message: 'Вкажи IP.')]
    #[Assert\Length(max: 64, maxMessage: 'IP не може бути довшим за {{ limit }} символів.')]
    private ?string $ip = null;

    /**
     * null — доступ і до web, і до api.
     */
    #[ORM\Column(length: 16, nullable: true, enumType: WhiteListType::class)]
    private ?WhiteListType $type = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Коментар не може бути довшим за {{ limit }} символів.')]
    private ?string $comment = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'white_list_user')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $users;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->users = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[Assert\Callback]
    public function validateIp(ExecutionContextInterface $context): void
    {
        if (null === $this->ip || '' === $this->ip) {
            return;
        }

        $parts = explode('/', $this->ip, 2);
        $v6 = false !== filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
        $valid = $v6 || false !== filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);

        if ($valid && isset($parts[1])) {
            $valid = ctype_digit($parts[1]) && (int) $parts[1] <= ($v6 ? 128 : 32);
        }

        if (!$valid) {
            $context->buildViolation('Вкажи IP-адресу або діапазон у форматі CIDR, наприклад 192.168.0.0/24 чи 2001:db8::/32.')
                ->atPath('ip')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function setIp(?string $ip): static
    {
        $this->ip = null === $ip ? null : trim($ip);

        return $this;
    }

    public function getType(): ?WhiteListType
    {
        return $this->type;
    }

    public function setType(?WhiteListType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $comment = null === $comment ? null : trim($comment);
        $this->comment = '' === $comment ? null : $comment;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): static
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
        }

        return $this;
    }

    public function removeUser(User $user): static
    {
        $this->users->removeElement($user);

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
