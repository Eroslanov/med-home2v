<?php

namespace App\Entity;

use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuditLogRepository::class)]
#[ORM\Table(name: 'audit_logs')]
#[ORM\HasLifecycleCallbacks]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $userId = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $userRole = null;

    #[ORM\Column(length: 100)]
    private ?string $action = null;

    #[ORM\Column(length: 255)]
    private ?string $entityClass = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $entityId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $entityName = null;

    #[ORM\Column(type: Types::JSON)]
    private array $changes = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->changes = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?string
    {
        return $this->userId;
    }

    public function setUserId(?string $userId): static
    {
        $this->userId = $userId;
        return $this;
    }

    public function getUserRole(): ?string
    {
        return $this->userRole;
    }

    public function setUserRole(?string $userRole): static
    {
        $this->userRole = $userRole;
        return $this;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(string $action): static
    {
        $this->action = $action;
        return $this;
    }

    public function getEntityClass(): ?string
    {
        return $this->entityClass;
    }

    public function setEntityClass(string $entityClass): static
    {
        // Сохраняем только короткое имя класса
        $parts = explode('\\', $entityClass);
        $this->entityClass = end($parts);
        return $this;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function setEntityId(?string $entityId): static
    {
        $this->entityId = $entityId;
        return $this;
    }

    public function getEntityName(): ?string
    {
        return $this->entityName;
    }

    public function setEntityName(?string $entityName): static
    {
        $this->entityName = $entityName;
        return $this;
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    public function setChanges(array $changes): static
    {
        $this->changes = $changes;
        return $this;
    }

    public function addChange(string $field, mixed $oldValue, mixed $newValue): static
    {
        $this->changes[] = [
            'field' => $field,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'timestamp' => date('Y-m-d H:i:s')
        ];

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): static
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getFormattedChanges(): string
    {
        $result = [];
        
        foreach ($this->changes as $change) {
            $result[] = sprintf(
                '%s: %s -> %s',
                $change['field'],
                $this->formatValue($change['old_value']),
                $this->formatValue($change['new_value'])
            );
        }
        
        return implode("\n", $result);
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '(пусто)';
        }
        
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        
        if (is_object($value)) {
            return '(объект)';
        }
        
        return (string) $value;
    }

    public function __toString(): string
    {
        return sprintf(
            '[%s] %s %s %s',
            $this->createdAt?->format('Y-m-d H:i:s'),
            $this->userId,
            $this->action,
            $this->entityClass
        );
    }
}