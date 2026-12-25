<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Entity;

use App\Module\Task\Domain\Enum\TaskPriority;
use App\Module\Task\Domain\Enum\TaskStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function mb_strlen;
use function trim;

#[Entity(table: 'tasks')]
class Task
{
    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'string(255)')]
    private string $title;
    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;
    #[Column(type: 'string(16)')]
    private string $status = 'todo';
    #[Column(type: 'string(16)')]
    private string $priority = 'normal';
    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $dueDate = null;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $completedAt = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $assigneeId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $managerId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $authorId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $documentId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;
    /** Тип CRM-сущности, к которой привязана задача (`deal` и т.п.). */
    #[Column(type: 'string(32)', nullable: true)]
    private ?string $entityType = null;
    /** Id сущности `entityType` (полиморфная ссылка без FK). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $entityId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $typeId = null;
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $workspaceId = null;
    /** Стадия канбана внутри рабочего пространства (`task_stages.id`). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $stageId = null;
    #[Column(type: 'integer')]
    private int $boardPosition = 0;
    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;
    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $title,
        ?int $authorId = null,
        TaskStatus $status = TaskStatus::Todo,
        TaskPriority $priority = TaskPriority::Normal,
        ?DateTimeImmutable $dueDate = null,
        ?int $assigneeId = null,
        ?int $projectId = null,
        ?int $counterpartyId = null,
        ?int $documentId = null,
        ?int $legalEntityId = null,
        ?string $description = null,
        int $boardPosition = 0,
        ?string $entityType = null,
        ?int $entityId = null,
        ?int $typeId = null,
        ?int $workspaceId = null,
        ?int $stageId = null,
        ?int $managerId = null,
    ) {
        $this->title = $title;
        $this->authorId = $authorId;
        $this->status = $status->value;
        $this->priority = $priority->value;
        $this->dueDate = $dueDate;
        $this->assigneeId = $assigneeId;
        $this->managerId = $managerId;
        $this->projectId = $projectId;
        $this->counterpartyId = $counterpartyId;
        $this->documentId = $documentId;
        $this->legalEntityId = $legalEntityId;
        $this->description = $description;
        $this->boardPosition = $boardPosition;
        $this->typeId = $typeId;
        $this->workspaceId = $workspaceId;
        $this->stageId = $stageId;
        $this->setEntityLink($entityType, $entityId);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
    public function getTitle(): string
    {
        return $this->title;
    }
    public function getDescription(): ?string
    {
        return $this->description;
    }
    public function getStatus(): TaskStatus
    {
        return TaskStatus::from($this->status);
    }
    public function getPriority(): TaskPriority
    {
        return TaskPriority::from($this->priority);
    }
    public function getDueDate(): ?DateTimeImmutable
    {
        return $this->dueDate;
    }
    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }
    public function getAssigneeId(): ?int
    {
        return $this->assigneeId;
    }
    public function getManagerId(): ?int
    {
        return $this->managerId;
    }
    public function getAuthorId(): ?int
    {
        return $this->authorId;
    }
    public function getProjectId(): ?int
    {
        return $this->projectId;
    }
    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }
    public function getDocumentId(): ?int
    {
        return $this->documentId;
    }
    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }
    public function getEntityType(): ?string
    {
        return $this->entityType;
    }
    public function getEntityId(): ?int
    {
        return $this->entityId;
    }
    public function getTypeId(): ?int
    {
        return $this->typeId;
    }
    public function getWorkspaceId(): ?int
    {
        return $this->workspaceId;
    }
    public function getStageId(): ?int
    {
        return $this->stageId;
    }
    public function getBoardPosition(): int
    {
        return $this->boardPosition;
    }
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }
    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function changeTitle(string $title): void
    {
        $this->title = $title;
        $this->touch();
    }
    public function changeDescription(?string $description): void
    {
        $this->description = $description;
        $this->touch();
    }
    public function changeStatus(TaskStatus $status): void
    {
        $this->status = $status->value;
        $this->touch();
    }
    public function changePriority(TaskPriority $priority): void
    {
        $this->priority = $priority->value;
        $this->touch();
    }
    public function changeDueDate(?DateTimeImmutable $dueDate): void
    {
        $this->dueDate = $dueDate;
        $this->touch();
    }
    public function changeAssignee(?int $assigneeId): void
    {
        $this->assigneeId = $assigneeId;
        $this->touch();
    }
    public function changeManager(?int $managerId): void
    {
        $this->managerId = $managerId;
        $this->touch();
    }
    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
        $this->touch();
    }
    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->touch();
    }
    public function changeDocument(?int $documentId): void
    {
        $this->documentId = $documentId;
        $this->touch();
    }
    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
        $this->touch();
    }
    /**
     * Привязка к CRM-сущности: либо обе части заданы, либо обе очищены.
     */
    public function changeEntityLink(?string $entityType, ?int $entityId): void
    {
        $this->setEntityLink($entityType, $entityId);
        $this->touch();
    }
    public function changeType(?int $typeId): void
    {
        $this->typeId = $typeId;
        $this->touch();
    }
    public function changeWorkspace(?int $workspaceId): void
    {
        $this->workspaceId = $workspaceId;
        $this->touch();
    }
    public function changeStage(?int $stageId): void
    {
        $this->stageId = $stageId;
        $this->touch();
    }
    public function changeBoardPosition(int $position): void
    {
        $this->boardPosition = $position;
        $this->touch();
    }
    public function complete(): void
    {
        $this->changeStatus(TaskStatus::Done);
        $this->completedAt = new DateTimeImmutable('today');
    }
    public function reopen(): void
    {
        $this->changeStatus(TaskStatus::Todo);
        $this->completedAt = null;
    }
    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
        $this->touch();
    }
    public function restore(): void
    {
        $this->deletedAt = null;
        $this->touch();
    }
    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function setEntityLink(?string $entityType, ?int $entityId): void
    {
        if ($entityType !== null) {
            $entityType = trim($entityType);
        }

        if ($entityType === null && $entityId === null) {
            $this->entityType = null;
            $this->entityId = null;

            return;
        }

        if ($entityType === null || $entityId === null) {
            throw new InvalidArgumentException('Task entity type and entity id must be set together.');
        }
        if ($entityType === '' || mb_strlen($entityType) > 32) {
            throw new InvalidArgumentException('Task entity type must be non-empty and at most 32 characters.');
        }
        if ($entityId < 1) {
            throw new InvalidArgumentException('Task entity id must be positive.');
        }

        $this->entityType = $entityType;
        $this->entityId = $entityId;
    }
}
