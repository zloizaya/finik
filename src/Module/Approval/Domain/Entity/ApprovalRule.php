<?php

declare(strict_types=1);

namespace App\Module\Approval\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

#[Entity(table: 'approval_rules')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class ApprovalRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 50)]
    private string $entityType;

    #[Column(type: 'integer')]
    private int $thresholdAmount;

    #[Column(type: 'string', length: 50)]
    private string $role;

    #[Column(type: 'boolean', default: true)]
    private bool $isActive = true;

    private DateTimeImmutable $createdAt;

    public function __construct(string $entityType, int $thresholdAmount, string $role, bool $isActive = true)
    {
        $this->entityType = $entityType;
        $this->thresholdAmount = $thresholdAmount;
        $this->role = $role;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEntityType(): string { return $this->entityType; }
    public function getThresholdAmount(): int { return $this->thresholdAmount; }
    public function getRole(): string { return $this->role; }
    public function isActive(): bool { return $this->isActive; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function activate(): void { $this->isActive = true; }
    public function deactivate(): void { $this->isActive = false; }
}
