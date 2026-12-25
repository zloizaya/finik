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

#[Entity(table: 'severance_calculations')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class SeveranceCalculation
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'integer', nullable: true)]
    private ?int $terminationHrOrderId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $contractId = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $terminationDate;

    #[Column(type: 'integer')]
    private int $severanceDays;

    #[Column(type: 'integer')]
    private int $severanceMultiplierBps;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $unusedVacationDays = 0;

    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    #[Column(type: 'integer', nullable: true)]
    private ?int $policyId = null;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $averageEarningsKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $averageDailyKopecks = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $severanceAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $vacationCompensationAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $exemptAmount = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $taxableAmount = 0;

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
        DateTimeImmutable $terminationDate,
        int $severanceDays,
        int $severanceMultiplierBps,
        int $unusedVacationDays = 0,
        ?int $terminationHrOrderId = null,
        ?int $contractId = null,
        ?int $createdByUserId = null,
    ) {
        if ($severanceDays < 1) {
            throw new InvalidArgumentException('Severance days must be positive.');
        }
        if ($severanceMultiplierBps < 1) {
            throw new InvalidArgumentException('Severance multiplier must be positive.');
        }
        if ($unusedVacationDays < 0) {
            throw new InvalidArgumentException('Unused vacation days must not be negative.');
        }
        $this->employee = $employee;
        $this->terminationDate = $terminationDate->setTime(0, 0, 0);
        $this->severanceDays = $severanceDays;
        $this->severanceMultiplierBps = $severanceMultiplierBps;
        $this->unusedVacationDays = $unusedVacationDays;
        $this->terminationHrOrderId = $terminationHrOrderId;
        $this->contractId = $contractId;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployee(): Employee { return $this->employee; }
    public function getEmployeeId(): int
    {
        $id = $this->employee->getId();
        if ($id === null) {
            throw new InvalidArgumentException('Severance employee must be persisted.');
        }
        return $id;
    }
    public function getTerminationHrOrderId(): ?int { return $this->terminationHrOrderId; }
    public function getContractId(): ?int { return $this->contractId; }
    public function getTerminationDate(): DateTimeImmutable { return $this->terminationDate; }
    public function getSeveranceDays(): int { return $this->severanceDays; }
    public function getSeveranceMultiplierBps(): int { return $this->severanceMultiplierBps; }
    public function getUnusedVacationDays(): int { return $this->unusedVacationDays; }
    public function getStatus(): string { return $this->status; }
    public function getStatusEnum(): AccrualStatus { return AccrualStatus::from($this->status); }
    public function getPolicyId(): ?int { return $this->policyId; }
    public function getAverageEarningsKopecks(): int { return $this->averageEarningsKopecks; }
    public function getAverageDailyKopecks(): int { return $this->averageDailyKopecks; }
    public function getSeveranceAmount(): int { return $this->severanceAmount; }
    public function getVacationCompensationAmount(): int { return $this->vacationCompensationAmount; }
    public function getExemptAmount(): int { return $this->exemptAmount; }
    public function getTaxableAmount(): int { return $this->taxableAmount; }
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
            throw new InvalidArgumentException('Cannot apply payout to this severance.');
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
        DateTimeImmutable $terminationDate,
        int $severanceDays,
        int $severanceMultiplierBps,
        int $unusedVacationDays,
        ?int $terminationHrOrderId,
        ?int $contractId,
    ): void {
        $this->assertDraft('changed');
        if ($severanceDays < 1 || $severanceMultiplierBps < 1 || $unusedVacationDays < 0) {
            throw new InvalidArgumentException('Invalid severance parameters.');
        }
        $this->employee = $employee;
        $this->terminationDate = $terminationDate->setTime(0, 0, 0);
        $this->severanceDays = $severanceDays;
        $this->severanceMultiplierBps = $severanceMultiplierBps;
        $this->unusedVacationDays = $unusedVacationDays;
        $this->terminationHrOrderId = $terminationHrOrderId;
        $this->contractId = $contractId;
    }

    public function applyCalculation(AccrualCalculationResult $result): void
    {
        $this->assertDraft('recalculated');
        $b = $result->breakdown;
        $this->policyId = $result->policyId;
        $this->averageEarningsKopecks = (int) ($b['average']['earningsKopecks'] ?? 0);
        $this->averageDailyKopecks = (int) ($b['averageDailyKopecks'] ?? 0);
        $this->severanceAmount = (int) ($b['severanceAmountKopecks'] ?? 0);
        $this->vacationCompensationAmount = (int) ($b['vacationCompensationKopecks'] ?? 0);
        $this->exemptAmount = (int) ($b['exemptAmountKopecks'] ?? 0);
        $this->taxableAmount = (int) ($b['taxableIncomeKopecks'] ?? 0);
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
            throw new InvalidArgumentException('Severance deduction must be between zero and net amount.');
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
            throw new InvalidArgumentException(sprintf('Severance in status "%s" cannot be approved.', $this->status));
        }
        $this->status = AccrualStatus::APPROVED->value;
    }

    public function markPaid(DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if (!$this->isApproved() && !$this->isPartiallyPaid()) {
            throw new InvalidArgumentException(sprintf('Severance in status "%s" cannot be paid.', $this->status));
        }
        $this->paidAt = $paidAt->setTime(0, 0, 0);
        $this->walletId = $walletId;
        $this->transactionId = $transactionId;
        $this->status = AccrualStatus::PAID->value;
    }

    public function markCancelled(): void
    {
        if ($this->hasPayouts()) {
            throw new InvalidArgumentException('Paid severance cannot be cancelled.');
        }
        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Severance is already cancelled.');
        }
        $this->status = AccrualStatus::CANCELLED->value;
    }

    private function assertDraft(string $action): void
    {
        if (!$this->isDraft()) {
            throw new InvalidArgumentException(sprintf('Severance in status "%s" cannot be %s.', $this->status, $action));
        }
    }
}
