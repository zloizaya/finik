<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Воронка сделок.
 *
 * Ровно одна воронка помечается `is_default` — инвариант сервиса.
 * `auto_won_stage_id`/`auto_lost_stage_id` включают автоматический перевод
 * сделок по оплате/просрочке.
 */
#[Entity(table: 'deal_pipelines')]
class DealPipeline
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isDefault = false;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $autoWonStageId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $autoLostStageId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        bool $isDefault = false,
        int $sortOrder = 0,
        ?int $autoWonStageId = null,
        ?int $autoLostStageId = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Deal pipeline name must not be empty.');
        }

        $this->name = trim($name);
        $this->isDefault = $isDefault;
        $this->sortOrder = $sortOrder;
        $this->autoWonStageId = $autoWonStageId;
        $this->autoLostStageId = $autoLostStageId;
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

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getAutoWonStageId(): ?int
    {
        return $this->autoWonStageId;
    }

    public function getAutoLostStageId(): ?int
    {
        return $this->autoLostStageId;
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
            throw new InvalidArgumentException('Deal pipeline name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function setDefault(bool $isDefault): void
    {
        $this->isDefault = $isDefault;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function changeAutoWonStage(?int $stageId): void
    {
        $this->autoWonStageId = $stageId;
        $this->touch();
    }

    public function changeAutoLostStage(?int $stageId): void
    {
        $this->autoLostStageId = $stageId;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
