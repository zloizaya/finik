<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Entity;

use App\Module\Deal\Domain\Enum\DealStageGroup;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Стадия воронки.
 *
 * В БД группа хранится в колонке `stage_group`, в API/TS называется `group`.
 */
#[Entity(table: 'deal_stages')]
class DealStage
{
    public const DEFAULT_COLOR = '#5A7DFF';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $pipelineId;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'string(16)', defaultValue: self::DEFAULT_COLOR)]
    private string $color = self::DEFAULT_COLOR;

    #[Column(name: 'stage_group', type: 'string(16)', defaultValue: DealStageGroup::Open->value)]
    private string $stageGroup = DealStageGroup::Open->value;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $pipelineId,
        string $name,
        int $sortOrder = 0,
        string $color = self::DEFAULT_COLOR,
        DealStageGroup $group = DealStageGroup::Open,
    ) {
        if ($pipelineId < 1) {
            throw new InvalidArgumentException('Deal stage pipeline id must be positive.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('Deal stage name must not be empty.');
        }

        $this->pipelineId = $pipelineId;
        $this->name = trim($name);
        $this->sortOrder = $sortOrder;
        $this->color = $color;
        $this->stageGroup = $group->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPipelineId(): int
    {
        return $this->pipelineId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getGroup(): DealStageGroup
    {
        return DealStageGroup::from($this->stageGroup);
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
            throw new InvalidArgumentException('Deal stage name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function changeColor(string $color): void
    {
        $this->color = $color;
        $this->touch();
    }

    public function changeGroup(DealStageGroup $group): void
    {
        $this->stageGroup = $group->value;
        $this->touch();
    }

    public function changePipeline(int $pipelineId): void
    {
        if ($pipelineId < 1) {
            throw new InvalidArgumentException('Deal stage pipeline id must be positive.');
        }

        $this->pipelineId = $pipelineId;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
