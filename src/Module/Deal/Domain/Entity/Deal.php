<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Entity;

use App\Module\Deal\Domain\Enum\DealStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Сделка CRM.
 *
 * Статус (`status`) и дата закрытия (`closed_at`) — производные от группы
 * стадии, но сущность их только хранит: пересчёт выполняет сервис.
 */
#[Entity(table: 'deals')]
class Deal
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $externalId = null;

    #[Column(type: 'string(255)')]
    private string $title;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** Сумма в минорных единицах валюты сделки. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $amount = 0;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'bigInteger')]
    private int $pipelineId;

    #[Column(type: 'bigInteger')]
    private int $stageId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $typeId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contractId = null;

    /** Контакт, привязанный к сделке. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $warehouseId = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $stockWrittenOffAt = null;

    #[Column(type: 'string(16)', defaultValue: DealStatus::Open->value)]
    private string $status = DealStatus::Open->value;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $automationPaused = false;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $dueDate = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $title,
        int $pipelineId,
        int $stageId,
        int $amount = 0,
        string $currency = 'RUB',
        ?string $description = null,
        ?int $typeId = null,
        ?int $counterpartyId = null,
        ?int $responsibleId = null,
        ?int $projectId = null,
        ?int $contractId = null,
        ?int $legalEntityId = null,
        ?DateTimeImmutable $dueDate = null,
        ?string $externalId = null,
        DealStatus $status = DealStatus::Open,
        ?int $contactId = null,
        ?DateTimeImmutable $createdAt = null,
        ?int $warehouseId = null,
    ) {
        if (trim($title) === '') {
            throw new InvalidArgumentException('Deal title must not be empty.');
        }
        if ($pipelineId < 1 || $stageId < 1) {
            throw new InvalidArgumentException('Deal pipeline and stage ids must be positive.');
        }
        if ($amount < 0) {
            throw new InvalidArgumentException('Deal amount must not be negative.');
        }
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Deal currency must be a 3-letter ISO code.');
        }

        $this->title = trim($title);
        $this->pipelineId = $pipelineId;
        $this->stageId = $stageId;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->typeId = $typeId;
        $this->counterpartyId = $counterpartyId;
        $this->responsibleId = $responsibleId;
        $this->projectId = $projectId;
        $this->contractId = $contractId;
        $this->legalEntityId = $legalEntityId;
        $this->dueDate = $dueDate;
        $this->externalId = $externalId === null || trim($externalId) === '' ? null : trim($externalId);
        $this->status = $status->value;
        $this->contactId = $contactId;
        $this->changeWarehouse($warehouseId);
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getPipelineId(): int
    {
        return $this->pipelineId;
    }

    public function getStageId(): int
    {
        return $this->stageId;
    }

    public function getTypeId(): ?int
    {
        return $this->typeId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getResponsibleId(): ?int
    {
        return $this->responsibleId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function getContractId(): ?int
    {
        return $this->contractId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function getStatus(): DealStatus
    {
        return DealStatus::from($this->status);
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isAutomationPaused(): bool
    {
        return $this->automationPaused;
    }

    public function getDueDate(): ?DateTimeImmutable
    {
        return $this->dueDate;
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

    public function changeExternalId(?string $externalId): void
    {
        $this->externalId = $externalId === null || trim($externalId) === '' ? null : trim($externalId);
        $this->touch();
    }

    public function changeTitle(string $title): void
    {
        if (trim($title) === '') {
            throw new InvalidArgumentException('Deal title must not be empty.');
        }

        $this->title = trim($title);
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->touch();
    }

    public function changeAmount(int $amount): void
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Deal amount must not be negative.');
        }

        $this->amount = $amount;
        $this->touch();
    }

    public function changeCurrency(string $currency): void
    {
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Deal currency must be a 3-letter ISO code.');
        }

        $this->currency = $currency;
        $this->touch();
    }

    /**
     * Переносит сделку на стадию; воронка синхронизируется со стадией.
     */
    public function changeStage(DealStage $stage): void
    {
        $stageId = $stage->getId();
        if ($stageId === null) {
            throw new InvalidArgumentException('Deal stage must be persisted before assignment.');
        }

        $this->stageId = $stageId;
        $this->pipelineId = $stage->getPipelineId();
        $this->touch();
    }

    public function changePipeline(int $pipelineId): void
    {
        if ($pipelineId < 1) {
            throw new InvalidArgumentException('Deal pipeline id must be positive.');
        }

        $this->pipelineId = $pipelineId;
        $this->touch();
    }

    public function changeType(?int $typeId): void
    {
        $this->typeId = $typeId;
        $this->touch();
    }

    public function changeResponsible(?int $responsibleId): void
    {
        $this->responsibleId = $responsibleId;
        $this->touch();
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
        $this->touch();
    }

    public function linkContract(?int $contractId): void
    {
        $this->contractId = $contractId;
        $this->touch();
    }

    public function linkCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
        $this->touch();
    }

    public function linkContact(?int $contactId): void
    {
        $this->contactId = $contactId;
        $this->touch();
    }

    public function changeDueDate(?DateTimeImmutable $dueDate): void
    {
        $this->dueDate = $dueDate;
        $this->touch();
    }

    public function changeStatus(DealStatus $status): void
    {
        $this->status = $status->value;
        $this->touch();
    }

    public function changeClosedAt(?DateTimeImmutable $closedAt): void
    {
        $this->closedAt = $closedAt;
        $this->touch();
    }

    public function pauseAutomation(): void
    {
        $this->automationPaused = true;
        $this->touch();
    }

    public function resumeAutomation(): void
    {
        $this->automationPaused = false;
        $this->touch();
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

    public function getWarehouseId(): ?int
    {
        return $this->warehouseId;
    }

    public function getStockWrittenOffAt(): ?DateTimeImmutable
    {
        return $this->stockWrittenOffAt;
    }

    public function changeWarehouse(?int $warehouseId): void
    {
        if ($warehouseId !== null && $warehouseId < 1) {
            throw new InvalidArgumentException('Deal warehouse id must be positive.');
        }

        $this->warehouseId = $warehouseId;
        $this->touch();
    }

    public function markStockWrittenOff(?DateTimeImmutable $at = null): void
    {
        $this->stockWrittenOffAt = $at ?? new DateTimeImmutable();
        $this->touch();
    }

    public function clearStockWrittenOff(): void
    {
        $this->stockWrittenOffAt = null;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
