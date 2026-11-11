<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Entity;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Заголовок бухгалтерской проводки (двойная запись).
 *
 * Суммы и баланс дебета/кредита проверяет PostingService; сущность хранит
 * статус и служебные поля. Строки проводки — отдельная сущность
 * AccountingEntryLine.
 */
#[Entity(table: 'accounting_entries')]
class AccountingEntry
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $entryDate;

    #[Column(type: 'string(255)')]
    private string $description;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $sourceEntityType = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $sourceEntityId = null;

    #[Column(type: 'string(32)')]
    private string $eventType;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'string(16)', defaultValue: EntryStatus::Draft->value)]
    private string $status = EntryStatus::Draft->value;

    #[Column(type: 'text', nullable: true)]
    private ?string $errorMessage = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $postedAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $reversalOfId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdBy = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        DateTimeImmutable $entryDate,
        string $description,
        AccountingEventType $eventType,
        ?string $sourceEntityType = null,
        ?int $sourceEntityId = null,
        ?int $dealId = null,
        ?int $createdBy = null,
        EntryStatus $status = EntryStatus::Draft,
    ) {
        if (trim($description) === '') {
            throw new InvalidArgumentException('Accounting entry description must not be empty.');
        }
        if (($sourceEntityType === null) !== ($sourceEntityId === null)) {
            throw new InvalidArgumentException(
                'Accounting entry source entity type and id must be set together.',
            );
        }

        $this->entryDate = $entryDate;
        $this->description = trim($description);
        $this->eventType = $eventType->value;
        $this->sourceEntityType = $sourceEntityType;
        $this->sourceEntityId = $sourceEntityId;
        $this->dealId = $dealId;
        $this->createdBy = $createdBy;
        $this->status = $status->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntryDate(): DateTimeImmutable
    {
        return $this->entryDate;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSourceEntityType(): ?string
    {
        return $this->sourceEntityType;
    }

    public function getSourceEntityId(): ?int
    {
        return $this->sourceEntityId;
    }

    public function getEventType(): AccountingEventType
    {
        return AccountingEventType::from($this->eventType);
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function getStatus(): EntryStatus
    {
        return EntryStatus::from($this->status);
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getPostedAt(): ?DateTimeImmutable
    {
        return $this->postedAt;
    }

    public function getReversalOfId(): ?int
    {
        return $this->reversalOfId;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeEntryDate(DateTimeImmutable $entryDate): void
    {
        $this->entryDate = $entryDate;
        $this->touch();
    }

    public function changeDescription(string $description): void
    {
        if (trim($description) === '') {
            throw new InvalidArgumentException('Accounting entry description must not be empty.');
        }

        $this->description = trim($description);
        $this->touch();
    }

    public function changeDeal(?int $dealId): void
    {
        $this->dealId = $dealId;
        $this->touch();
    }

    public function changeReversalOf(?int $reversalOfId): void
    {
        $this->reversalOfId = $reversalOfId;
        $this->touch();
    }

    public function markPosted(DateTimeImmutable $postedAt): void
    {
        $this->status = EntryStatus::Posted->value;
        $this->postedAt = $postedAt;
        $this->errorMessage = null;
        $this->touch();
    }

    public function markReversed(): void
    {
        $this->status = EntryStatus::Reversed->value;
        $this->touch();
    }

    public function markFailed(string $errorMessage): void
    {
        $this->status = EntryStatus::Failed->value;
        $this->errorMessage = trim($errorMessage);
        $this->touch();
    }

    public function resetToDraft(): void
    {
        $this->status = EntryStatus::Draft->value;
        $this->postedAt = null;
        $this->errorMessage = null;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
