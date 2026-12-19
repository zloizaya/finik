<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Стадия канбана задач внутри рабочего пространства.
 *
 * Стадии принадлежат пространству целиком: у каждого workspace свой набор
 * колонок, цветов и порядка. Завершение/отмена определяются указателями
 * пространства (`doneStageId`/`cancelledStageId`), а не полем стадии.
 */
#[Entity(table: 'task_stages')]
class TaskStage
{
    public const DEFAULT_COLOR = '#2563EB';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $workspaceId;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'string(16)', nullable: true)]
    private ?string $color = null;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $workspaceId,
        string $name,
        int $sortOrder = 0,
        ?string $color = self::DEFAULT_COLOR,
    ) {
        if ($workspaceId < 1) {
            throw new InvalidArgumentException('Task stage workspace id must be positive.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('Task stage name must not be empty.');
        }

        $this->workspaceId = $workspaceId;
        $this->name = trim($name);
        $this->sortOrder = $sortOrder;
        $this->color = $color;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWorkspaceId(): int
    {
        return $this->workspaceId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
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
            throw new InvalidArgumentException('Task stage name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeColor(?string $color): void
    {
        $this->color = $color;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
