<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\AccrualStatus;
use App\Module\Payroll\Domain\ValueObject\AccrualCalculationResult;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function is_array;
use function is_string;

#[Entity(table: 'vacation_calculations')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class VacationCalculation
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'integer', nullable: true)]
    private ?int $hrOrderId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $absenceId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $policyId = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date')]
    private DateTimeImmutable $endDate;

    #[Column(type: 'integer')]
    private int $days;

    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualEarningsKopecks = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualAverageDailyKopecks = null;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $averageEarningsKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $averageDailyKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $grossAmount = 0;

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
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $days = null,
        ?int $hrOrderId = null,
        ?int $absenceId = null,
        ?int $manualEarningsKopecks = null,
        ?int $manualAverageDailyKopecks = null,
        ?int $createdByUserId = null,
    ) {
        $this->employee = $employee;
        $this->startDate = self::normalizeDate($startDate);
        $this->endDate = self::normalizeDate($endDate);
        self::assertRange($this->startDate, $this->endDate);
        $this->days = $days ?? ((int) $this->startDate->diff($this->endDate)->days + 1);
        if ($this->days < 1) {
            throw new InvalidArgumentException('Vacation days must be positive.');
        }
        $this->hrOrderId = self::positiveNullable($hrOrderId, 'hrOrderId');
        $this->absenceId = self::positiveNullable($absenceId, 'absenceId');
        $this->manualEarningsKopecks = self::nonNegativeNullable($manualEarningsKopecks, 'manualEarningsKopecks');
        $this->manualAverageDailyKopecks = self::nonNegativeNullable($manualAverageDailyKopecks, 'manualAverageDailyKopecks');
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): Employee
    {
        return $this->employee;
    }

    public function getEmployeeId(): int
    {
        $id = $this->employee->getId();
        if ($id === null) {
            throw new InvalidArgumentException('Vacation employee must be persisted.');
        }

        return $id;
    }

    public function getHrOrderId(): ?int { return $this->hrOrderId; }
    public function getAbsenceId(): ?int { return $this->absenceId; }
    public function getPolicyId(): ?int { return $this->policyId; }
    public function getStartDate(): DateTimeImmutable { return $this->startDate; }
    public function getEndDate(): DateTimeImmutable { return $this->endDate; }
    public function getDays(): int { return $this->days; }
    public function getStatus(): string { return $this->status; }
    public function getStatusEnum(): AccrualStatus { return AccrualStatus::from($this->status); }
    public function getManualEarningsKopecks(): ?int { return $this->manualEarningsKopecks; }
    public function getManualAverageDailyKopecks(): ?int { return $this->manualAverageDailyKopecks; }
    public function getAverageEarningsKopecks(): int { return $this->averageEarningsKopecks; }
    public function getAverageDailyKopecks(): int { return $this->averageDailyKopecks; }
    public function getGrossAmount(): int { return $this->grossAmount; }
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
            throw new InvalidArgumentException('Cannot apply payout to this vacation.');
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
    public function isActive(): bool { return !$this->isCancelled(); }

    /**
     * @return list<string>
     */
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
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $days,
        ?int $hrOrderId,
        ?int $absenceId,
        ?int $manualEarningsKopecks,
        ?int $manualAverageDailyKopecks,
    ): void {
        $this->assertDraft('changed');
        $start = self::normalizeDate($startDate);
        $end = self::normalizeDate($endDate);
        self::assertRange($start, $end);
        $nextDays = $days ?? ((int) $start->diff($end)->days + 1);
        if ($nextDays < 1) {
            throw new InvalidArgumentException('Vacation days must be positive.');
        }
        $this->employee = $employee;
        $this->startDate = $start;
        $this->endDate = $end;
        $this->days = $nextDays;
        $this->hrOrderId = self::positiveNullable($hrOrderId, 'hrOrderId');
        $this->absenceId = self::positiveNullable($absenceId, 'absenceId');
        $this->manualEarningsKopecks = self::nonNegativeNullable($manualEarningsKopecks, 'manualEarningsKopecks');
        $this->manualAverageDailyKopecks = self::nonNegativeNullable($manualAverageDailyKopecks, 'manualAverageDailyKopecks');
    }

    public function applyCalculation(AccrualCalculationResult $result): void
    {
        $this->assertDraft('recalculated');
        $this->policyId = $result->policyId;
        $this->averageEarningsKopecks = (int) ($result->breakdown['averageEarningsKopecks'] ?? 0);
        $this->averageDailyKopecks = (int) ($result->breakdown['averageDailyKopecks'] ?? 0);
        $this->grossAmount = $result->gross;
        $this->ndfl = $result->ndfl;
        $this->contributions = $result->contributions;
        $this->netAmount = $result->net;
        $this->deductionAmount = 0;
        $this->payableAmount = $result->net;
        $this->breakdown = $result->breakdown;
    }

    public function applyEnforcement(int $deductionAmount): void
    {
        if ($deductionAmount < 0 || $deductionAmount > $this->netAmount) {
            throw new InvalidArgumentException('Vacation deduction must be between zero and net amount.');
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
            throw new InvalidArgumentException(sprintf('Vacation in status "%s" cannot be approved.', $this->status));
        }
        $this->status = AccrualStatus::APPROVED->value;
    }

    public function markPaid(DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if (!$this->isApproved() && !$this->isPartiallyPaid()) {
            throw new InvalidArgumentException(sprintf('Vacation in status "%s" cannot be paid.', $this->status));
        }
        $this->paidAt = self::normalizeDate($paidAt);
        $this->walletId = $walletId;
        $this->transactionId = $transactionId;
        $this->status = AccrualStatus::PAID->value;
    }

    public function markCancelled(): void
    {
        if ($this->hasPayouts()) {
            throw new InvalidArgumentException('Paid vacation cannot be cancelled.');
        }
        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Vacation is already cancelled.');
        }
        $this->status = AccrualStatus::CANCELLED->value;
    }

    private function assertDraft(string $action): void
    {
        if (!$this->isDraft()) {
            throw new InvalidArgumentException(sprintf('Vacation in status "%s" cannot be %s.', $this->status, $action));
        }
    }

    private static function normalizeDate(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTime(0, 0, 0);
    }

    private static function assertRange(DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        if ($start > $end) {
            throw new InvalidArgumentException('Vacation start date must not be later than end date.');
        }
    }

    private static function positiveNullable(?int $value, string $field): ?int
    {
        if ($value !== null && $value < 1) {
            throw new InvalidArgumentException($field . ' must be positive.');
        }

        return $value;
    }

    private static function nonNegativeNullable(?int $value, string $field): ?int
    {
        if ($value !== null && $value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }

        return $value;
    }
}
