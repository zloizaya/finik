<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function preg_match;
use function trim;

/**
 * Рабочее пространство задач (общее для всей компании).
 *
 * Ровно одно пространство помечается `is_default` — инвариант сервиса и
 * миграции. Задачи без явно выбранного пространства попадают в дефолтное.
 */
#[Entity(table: 'task_workspaces')]
class TaskWorkspace
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'string(500)', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'string(16)', nullable: true)]
    private ?string $color = null;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isDefault = false;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $doneStageId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $cancelledStageId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        ?string $description = null,
        ?string $color = null,
        int $sortOrder = 0,
        bool $isDefault = false,
        ?int $doneStageId = null,
        ?int $cancelledStageId = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Task workspace name must not be empty.');
        }
        if ($color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw new InvalidArgumentException('Task workspace color must match #RRGGBB.');
        }

        $this->name = trim($name);
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->color = $color;
        $this->sortOrder = $sortOrder;
        $this->isDefault = $isDefault;
        $this->doneStageId = $doneStageId;
        $this->cancelledStageId = $cancelledStageId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function getDoneStageId(): ?int
    {
        return $this->doneStageId;
    }

    public function getCancelledStageId(): ?int
    {
        return $this->cancelledStageId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Task workspace name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->touch();
    }

    public function changeColor(?string $color): void
    {
        if ($color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw new InvalidArgumentException('Task workspace color must match #RRGGBB.');
        }

        $this->color = $color;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function changeDoneStage(?int $stageId): void
    {
        $this->doneStageId = $stageId;
        $this->touch();
    }

    public function changeCancelledStage(?int $stageId): void
    {
        $this->cancelledStageId = $stageId;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
