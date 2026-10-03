<?php

declare(strict_types=1);

namespace App\Module\Approval\Domain\Entity;

use App\Module\Approval\Domain\Enum\ApprovalStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

#[Entity(table: 'approval_requests')]
#[Index(['status', 'entity_type'])]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class ApprovalRequest
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 50)]
    private string $entityType;

    #[Column(type: 'integer')]
    private int $entityId;

    #[Column(type: 'integer', nullable: true)]
    private ?int $requestedBy = null;

    #[Column(type: 'enum', enum: ApprovalStatus::class)]
    private ApprovalStatus $status;

    #[Column(type: 'integer', nullable: true)]
    private ?int $approverId = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    public function __construct(string $entityType, int $entityId, ?int $requestedBy = null)
    {
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->requestedBy = $requestedBy;
        $this->status = ApprovalStatus::PENDING;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEntityType(): string { return $this->entityType; }
    public function getEntityId(): int { return $this->entityId; }
    public function getRequestedBy(): ?int { return $this->requestedBy; }
    public function getStatus(): ApprovalStatus { return $this->status; }
    public function getApproverId(): ?int { return $this->approverId; }
    public function getComment(): ?string { return $this->comment; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getDecidedAt(): ?DateTimeImmutable { return $this->decidedAt; }

    public function approve(int $approverId, ?string $comment = null): void
    {
        $this->status = ApprovalStatus::APPROVED;
        $this->approverId = $approverId;
        $this->comment = $comment;
        $this->decidedAt = new DateTimeImmutable();
    }

    public function reject(int $approverId, ?string $comment = null): void
    {
        $this->status = ApprovalStatus::REJECTED;
        $this->approverId = $approverId;
        $this->comment = $comment;
        $this->decidedAt = new DateTimeImmutable();
    }
}
