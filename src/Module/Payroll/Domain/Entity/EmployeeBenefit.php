<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\AccrualStatus;
use App\Module\Payroll\Domain\Enum\BenefitKind;
use App\Module\Payroll\Domain\Enum\BenefitMode;
use App\Module\Payroll\Domain\ValueObject\BenefitCalculationResult;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function is_array;
use function is_string;

#[Entity(table: 'employee_benefits')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EmployeeBenefit
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'string(32)')]
    private string $kind;

    #[Column(type: 'string(16)', defaultValue: 'informational')]
    private string $mode = 'informational';

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $endDate = null;

    #[Column(type: 'string(16)', nullable: true)]
    private ?string $maternityCase = null;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $childOrder = 1;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $days = 0;

    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    #[Column(type: 'integer', nullable: true)]
    private ?int $policyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualEarningsYear1Kopecks = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualEarningsYear2Kopecks = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $manualExcludedDays = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualAmountKopecks = null;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $grossAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $informationalAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $employerAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $ndfl = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $contributions = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $netAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $deductionAmount = 0;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $payableAmount = null;
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $paidAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $taxableIncome = 0;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $breakdown = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        Employee $employee,
        BenefitKind|string $kind,
        BenefitMode|string $mode,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate = null,
        ?string $maternityCase = null,
        int $childOrder = 1,
        ?int $manualEarningsYear1Kopecks = null,
        ?int $manualEarningsYear2Kopecks = null,
        ?int $manualExcludedDays = null,
        ?int $manualAmountKopecks = null,
        ?int $createdByUserId = null,
    ) {
        $this->employee = $employee;
        $this->kind = $kind instanceof BenefitKind ? $kind->value : BenefitKind::from($kind)->value;
        $this->mode = $mode instanceof BenefitMode ? $mode->value : BenefitMode::from($mode)->value;
        $this->startDate = self::normalizeDate($startDate);
        $this->endDate = $endDate !== null ? self::normalizeDate($endDate) : null;
        if ($this->endDate !== null && $this->endDate < $this->startDate) {
            throw new InvalidArgumentException('Benefit end date must not be earlier than start date.');
        }
        $this->maternityCase = $maternityCase !== null ? trim($maternityCase) : null;
        if ($this->maternityCase === '') {
            $this->maternityCase = null;
        }
        if ($this->kind === BenefitKind::MATERNITY->value && $this->maternityCase === null) {
            $this->maternityCase = 'normal';
        }
        if ($childOrder < 1) {
            throw new InvalidArgumentException('Child order must be positive.');
        }
        $this->childOrder = $childOrder;
        $this->manualEarningsYear1Kopecks = self::nonNegativeNullable($manualEarningsYear1Kopecks, 'manualEarningsYear1Kopecks');
        $this->manualEarningsYear2Kopecks = self::nonNegativeNullable($manualEarningsYear2Kopecks, 'manualEarningsYear2Kopecks');
        $this->manualExcludedDays = $manualExcludedDays !== null && $manualExcludedDays >= 0 ? $manualExcludedDays : null;
        if ($manualExcludedDays !== null && $manualExcludedDays < 0) {
            throw new InvalidArgumentException('manualExcludedDays must be non-negative.');
        }
        $this->manualAmountKopecks = self::nonNegativeNullable($manualAmountKopecks, 'manualAmountKopecks');
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployee(): Employee { return $this->employee; }
    public function getEmployeeId(): int
    {
        $id = $this->employee->getId();
        if ($id === null) {
            throw new InvalidArgumentException('Benefit employee must be persisted.');
        }
        return $id;
    }
    public function getKind(): string { return $this->kind; }
    public function getKindEnum(): BenefitKind { return BenefitKind::from($this->kind); }
    public function getMode(): string { return $this->mode; }
    public function getModeEnum(): BenefitMode { return BenefitMode::from($this->mode); }
    public function isInformational(): bool { return $this->getModeEnum()->isInformational(); }
    public function getStartDate(): DateTimeImmutable { return $this->startDate; }
    public function getEndDate(): ?DateTimeImmutable { return $this->endDate; }
    public function getMaternityCase(): ?string { return $this->maternityCase; }
    public function getChildOrder(): int { return $this->childOrder; }
    public function getDays(): int { return $this->days; }
    public function getStatus(): string { return $this->status; }
    public function getStatusEnum(): AccrualStatus { return AccrualStatus::from($this->status); }
    public function getPolicyId(): ?int { return $this->policyId; }
    public function getManualEarningsYear1Kopecks(): ?int { return $this->manualEarningsYear1Kopecks; }
    public function getManualEarningsYear2Kopecks(): ?int { return $this->manualEarningsYear2Kopecks; }
    public function getManualExcludedDays(): ?int { return $this->manualExcludedDays; }
    public function getManualAmountKopecks(): ?int { return $this->manualAmountKopecks; }
    public function getGrossAmount(): int { return $this->grossAmount; }
    public function getInformationalAmount(): int { return $this->informationalAmount; }
    public function getEmployerAmount(): int { return $this->employerAmount; }
    public function getNdfl(): int { return $this->ndfl; }
    public function getContributions(): int { return $this->contributions; }
    public function getNetAmount(): int { return $this->netAmount; }
    public function getDeductionAmount(): int { return $this->deductionAmount; }
    public function getPayableAmount(): int
    {
        return $this->payableAmount ?? max(0, $this->netAmount - $this->deductionAmount);
    }

    public function getPaidAmount(): int
    {
        return $this->paidAmount;
    }

    public function getRemainingAmount(): int
    {
        return max(0, $this->getPayableAmount() - $this->paidAmount);
    }

    public function isPartiallyPaid(): bool
    {
        return $this->status === AccrualStatus::PARTIALLY_PAID->value;
    }

    public function hasPayouts(): bool
    {
        return $this->paidAmount > 0;
    }

    public function applyPayout(int $amount, DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if ($this->isCancelled() || $this->isPaid()) {
            throw new InvalidArgumentException('Cannot apply payout to this benefit.');
        }
        $remaining = $this->getRemainingAmount();
        if ($amount < 1 || $amount > $remaining) {
            throw new InvalidArgumentException('Payout amount must be between 1 and remaining amount.');
        }
        $this->paidAmount += $amount;
        if ($this->paidAmount >= $this->getPayableAmount()) {
            $this->paidAmount = $this->getPayableAmount();
            $this->paidAt = $paidAt->setTime(0, 0, 0);
            $this->walletId = $walletId;
            $this->transactionId = $transactionId;
            $this->paidAmount = $this->getPayableAmount();
        $this->status = AccrualStatus::PAID->value;
        } else {
            $this->status = AccrualStatus::PARTIALLY_PAID->value;
        }
    }
    public function getTaxableIncome(): int { return $this->taxableIncome; }
    /** @return array<array-key, mixed>|null */
    public function getBreakdown(): ?array { return $this->breakdown; }
    public function getPaidAt(): ?DateTimeImmutable { return $this->paidAt; }
    public function getWalletId(): ?int { return $this->walletId; }
    public function getTransactionId(): ?int { return $this->transactionId; }
    public function getCreatedByUserId(): ?int { return $this->createdByUserId; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?DateTimeImmutable { return $this->updatedAt; }

    public function isDraft(): bool { return $this->status === AccrualStatus::DRAFT->value; }
    public function isApproved(): bool { return $this->status === AccrualStatus::APPROVED->value; }
    public function isPaid(): bool { return $this->status === AccrualStatus::PAID->value; }
    public function isCancelled(): bool { return $this->status === AccrualStatus::CANCELLED->value; }

    /** @return list<string> */
    public function getWarnings(): array
    {
        $warnings = is_array($this->breakdown) ? ($this->breakdown['warnings'] ?? []) : [];
        if (!is_array($warnings)) {
            return [];
        }
        $result = [];
        foreach ($warnings as $warning) {
            if (is_string($warning)) {
                $result[] = $warning;
            }
        }
        return $result;
    }

    public function change(
        Employee $employee,
        BenefitKind $kind,
        BenefitMode $mode,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate,
        ?string $maternityCase,
        int $childOrder,
        ?int $manualYear1,
        ?int $manualYear2,
        ?int $manualExcludedDays,
        ?int $manualAmount,
    ): void {
        $this->assertDraft('changed');
        $this->employee = $employee;
        $this->kind = $kind->value;
        $this->mode = $mode->value;
        $start = self::normalizeDate($startDate);
        $end = $endDate !== null ? self::normalizeDate($endDate) : null;
        if ($end !== null && $end < $start) {
            throw new InvalidArgumentException('Benefit end date must not be earlier than start date.');
        }
        $this->startDate = $start;
        $this->endDate = $end;
        $case = $maternityCase !== null ? trim($maternityCase) : null;
        $this->maternityCase = $case === '' ? null : $case;
        if ($kind === BenefitKind::MATERNITY && $this->maternityCase === null) {
            $this->maternityCase = 'normal';
        }
        if ($childOrder < 1) {
            throw new InvalidArgumentException('Child order must be positive.');
        }
        $this->childOrder = $childOrder;
        $this->manualEarningsYear1Kopecks = self::nonNegativeNullable($manualYear1, 'manualEarningsYear1Kopecks');
        $this->manualEarningsYear2Kopecks = self::nonNegativeNullable($manualYear2, 'manualEarningsYear2Kopecks');
        if ($manualExcludedDays !== null && $manualExcludedDays < 0) {
            throw new InvalidArgumentException('manualExcludedDays must be non-negative.');
        }
        $this->manualExcludedDays = $manualExcludedDays;
        $this->manualAmountKopecks = self::nonNegativeNullable($manualAmount, 'manualAmountKopecks');
    }

    /**
     * @param list<array<string, mixed>> $accrualRows
     */
    public function applyCalculation(BenefitCalculationResult $result, array $accrualRows): void
    {
        $this->assertDraft('recalculated');
        $this->policyId = $result->policyId;
        $this->grossAmount = $result->grossAmount;
        $this->informationalAmount = $result->informationalAmount;
        $this->employerAmount = $result->employerAmount;
        $this->ndfl = $result->ndfl;
        $this->contributions = $result->contributions;
        $this->netAmount = $result->netAmount;
        $this->taxableIncome = $result->taxableIncome;
        $this->deductionAmount = 0;
        $this->payableAmount = $result->netAmount;
        $this->breakdown = $result->breakdown;
        $days = 0;
        foreach ($accrualRows as $row) {
            $days += (int) ($row['days'] ?? 0);
        }
        $this->days = $days;
    }

    public function applyEnforcement(int $deductionAmount): void
    {
        if ($deductionAmount < 0 || $deductionAmount > $this->netAmount) {
            throw new InvalidArgumentException('Benefit deduction must be between zero and net amount.');
        }
        $this->deductionAmount = $deductionAmount;
        $this->payableAmount = $this->netAmount - $deductionAmount;
        if (is_array($this->breakdown)) {
            $this->breakdown['enforcement'] = [
                'deductionAmount' => $deductionAmount,
                'payableAmount' => $this->payableAmount,
            ];
        }
    }

    public function markApproved(): void
    {
        if (!$this->isDraft()) {
            throw new InvalidArgumentException(sprintf('Benefit in status "%s" cannot be approved.', $this->status));
        }
        $this->status = AccrualStatus::APPROVED->value;
    }

    public function markPaid(DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if (!$this->isApproved() && !$this->isPartiallyPaid()) {
            throw new InvalidArgumentException(sprintf('Benefit in status "%s" cannot be paid.', $this->status));
        }
        $this->paidAt = self::normalizeDate($paidAt);
        $this->walletId = $walletId;
        $this->transactionId = $transactionId;
        $this->status = AccrualStatus::PAID->value;
    }

    public function markCancelled(): void
    {
        if ($this->hasPayouts()) {
            throw new InvalidArgumentException('Paid benefit cannot be cancelled.');
        }
        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Benefit is already cancelled.');
        }
        $this->status = AccrualStatus::CANCELLED->value;
    }

    private function assertDraft(string $action): void
    {
        if (!$this->isDraft()) {
            throw new InvalidArgumentException(sprintf('Benefit in status "%s" cannot be %s.', $this->status, $action));
        }
    }

    private static function normalizeDate(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTime(0, 0, 0);
    }

    private static function nonNegativeNullable(?int $value, string $field): ?int
    {
        if ($value !== null && $value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }
        return $value;
    }
}
