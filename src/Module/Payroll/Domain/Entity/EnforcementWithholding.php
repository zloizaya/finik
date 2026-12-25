<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\EnforcementWithholdingStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'enforcement_withholdings')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EnforcementWithholding
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $documentId;

    #[Column(type: 'integer')]
    private int $employeeId;

    /** payroll|vacation|severance|benefit */
    #[Column(type: 'string(32)')]
    private string $sourceType;

    #[Column(type: 'integer')]
    private int $sourceId;

    #[Column(type: 'date')]
    private DateTimeImmutable $accrualDate;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $baseAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $claimedAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $withheldAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $transferredAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $arrearsBefore = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $arrearsAfter = 0;

    #[Column(type: 'integer', defaultValue: 100)]
    private int $priority = 100;

    #[Column(type: 'string(16)', defaultValue: 'withheld')]
    private string $status = 'withheld';

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $transferredAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $documentId,
        int $employeeId,
        string $sourceType,
        int $sourceId,
        DateTimeImmutable $accrualDate,
        int $baseAmount,
        int $claimedAmount,
        int $withheldAmount,
        int $arrearsBefore,
        int $arrearsAfter,
        int $priority,
    ) {
        if (
            $documentId < 1 || $employeeId < 1 || $sourceId < 1
            || $baseAmount < 0 || $claimedAmount < 0 || $withheldAmount < 0
            || $arrearsBefore < 0 || $arrearsAfter < 0 || $priority < 1
        ) {
            throw new InvalidArgumentException('Invalid enforcement withholding values.');
        }
        $this->documentId = $documentId;
        $this->employeeId = $employeeId;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->accrualDate = $accrualDate->setTime(0, 0, 0);
        $this->baseAmount = $baseAmount;
        $this->claimedAmount = $claimedAmount;
        $this->withheldAmount = $withheldAmount;
        $this->arrearsBefore = $arrearsBefore;
        $this->arrearsAfter = $arrearsAfter;
        $this->priority = $priority;
        $this->status = EnforcementWithholdingStatus::WITHHELD->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDocumentId(): int { return $this->documentId; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getSourceType(): string { return $this->sourceType; }
    public function getSourceId(): int { return $this->sourceId; }
    public function getAccrualDate(): DateTimeImmutable { return $this->accrualDate; }
    public function getBaseAmount(): int { return $this->baseAmount; }
    public function getClaimedAmount(): int { return $this->claimedAmount; }
    public function getWithheldAmount(): int { return $this->withheldAmount; }
    public function getTransferredAmount(): int { return $this->transferredAmount; }
    public function getArrearsBefore(): int { return $this->arrearsBefore; }
    public function getArrearsAfter(): int { return $this->arrearsAfter; }
    public function getPriority(): int { return $this->priority; }
    public function getStatus(): string { return $this->status; }
    public function getStatusEnum(): EnforcementWithholdingStatus { return EnforcementWithholdingStatus::from($this->status); }
    public function getTransferredAt(): ?DateTimeImmutable { return $this->transferredAt; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    public function markTransferred(?DateTimeImmutable $at = null): void
    {
        if ($this->status !== EnforcementWithholdingStatus::WITHHELD->value) {
            throw new InvalidArgumentException(sprintf('Withholding in status "%s" cannot be transferred.', $this->status));
        }
        $this->status = EnforcementWithholdingStatus::TRANSFERRED->value;
        $this->transferredAmount = $this->withheldAmount;
        $this->transferredAt = $at ?? new DateTimeImmutable();
    }

    public function markCancelled(): void
    {
        if ($this->status === EnforcementWithholdingStatus::TRANSFERRED->value) {
            throw new InvalidArgumentException('Transferred withholding cannot be cancelled.');
        }
        $this->status = EnforcementWithholdingStatus::CANCELLED->value;
        $this->transferredAmount = 0;
    }
}
