<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Payroll\Domain\Entity;

use App\Module\Payroll\Domain\Enum\PayrollPaymentStatus;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'payroll_payments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PayrollPayment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodStart;

    #[Column(type: 'date')]
    private DateTimeImmutable $periodEnd;

    /** Начислено в копейках (gross). */
    #[Column(type: 'bigInteger')]
    private int $grossAmount;

    /** НДФЛ в копейках. */
    #[Column(type: 'bigInteger')]
    private int $ndfl;

    /** Страховые взносы работодателя в копейках (в выплату не входят). */
    #[Column(type: 'bigInteger')]
    private int $contributions;

    /** К выплате в копейках (gross − НДФЛ). */
    #[Column(type: 'bigInteger')]
    private int $netAmount;

    /** Удержания по исполнительным документам (post-NDFL). */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $deductionAmount = 0;

    /** К фактической выплате: netAmount − deductionAmount (nullable у legacy). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $payableAmount = null;
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $paidAmount = 0;

    /** Политика, по которой рассчитано начисление (null у legacy-строк). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $policyId = null;

    /**
     * Снимок деталей расчёта (null у legacy-строк).
     *
     * @var array<array-key, mixed>|null
     */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $breakdown = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $recalculatedAt = null;

    /** ISO 4217 — валюта начисления (валюта сотрудника на момент расчёта). */
    #[Column(type: 'string(3)')]
    private string $currency;

    /** calculated|paid|cancelled — см. PayrollPaymentStatus. */
    #[Column(type: 'string(16)', defaultValue: 'calculated')]
    private string $status = 'calculated';

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $walletId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $breakdown
     */
    public function __construct(
        Employee $employee,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        PayrollAmount $amount,
        ?int $policyId = null,
        ?array $breakdown = null,
    ) {
        self::assertPeriod($periodStart, $periodEnd);

        $this->employee = $employee;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->currency = $amount->currency;
        $this->policyId = $policyId;
        $this->breakdown = $breakdown;
        $this->createdAt = new DateTimeImmutable();
        $this->applyAmount($amount);
    }

    public static function assertPeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): void
    {
        if ($periodStart > $periodEnd) {
            throw new InvalidArgumentException('Period start must not be later than period end.');
        }

        if ($periodStart->format('Y-m') !== $periodEnd->format('Y-m')) {
            throw new InvalidArgumentException('Payroll period must be within a single month.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): Employee
    {
        return $this->employee;
    }

    public function getPeriodStart(): DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getGrossAmount(): int
    {
        return $this->grossAmount;
    }

    public function getNdfl(): int
    {
        return $this->ndfl;
    }

    public function getContributions(): int
    {
        return $this->contributions;
    }

    public function getNetAmount(): int
    {
        return $this->netAmount;
    }

    public function getDeductionAmount(): int
    {
        return $this->deductionAmount;
    }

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
        return $this->getStatusEnum() === PayrollPaymentStatus::PARTIALLY_PAID;
    }

    public function hasPayouts(): bool
    {
        return $this->paidAmount > 0;
    }

    public function applyPayout(int $amount, DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Cancelled payroll cannot be paid.');
        }
        if ($this->isPaid() || $this->getRemainingAmount() === 0) {
            throw new InvalidArgumentException('Payroll payment is already paid.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payout amount must be positive.');
        }
        if ($amount > $this->getRemainingAmount()) {
            throw new InvalidArgumentException('Payout amount exceeds remaining payable amount.');
        }
        $this->paidAmount += $amount;
        if ($this->paidAmount >= $this->getPayableAmount()) {
            $this->paidAmount = $this->getPayableAmount();
            $this->paidAt = $paidAt->setTime(0, 0, 0);
            $this->walletId = $walletId;
            $this->transactionId = $transactionId;
            $this->status = PayrollPaymentStatus::PAID->value;
        } else {
            $this->status = PayrollPaymentStatus::PARTIALLY_PAID->value;
        }
    }

    public function applyEnforcement(int $deductionAmount): void
    {
        if ($deductionAmount < 0 || $deductionAmount > $this->netAmount) {
            throw new InvalidArgumentException('Payroll deduction must be between zero and net amount.');
        }
        $this->deductionAmount = $deductionAmount;
        $this->payableAmount = $this->netAmount - $deductionAmount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getPolicyId(): ?int
    {
        return $this->policyId;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getBreakdown(): ?array
    {
        return $this->breakdown;
    }

    public function shouldConsiderAbsences(): bool
    {
        return ($this->breakdown['absenceAccounting'] ?? 'consider') !== 'ignore';
    }

    public function getRecalculatedAt(): ?DateTimeImmutable
    {
        return $this->recalculatedAt;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusEnum(): PayrollPaymentStatus
    {
        return PayrollPaymentStatus::from($this->status);
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isPaid(): bool
    {
        return $this->getStatusEnum() === PayrollPaymentStatus::PAID;
    }

    public function isCancelled(): bool
    {
        return $this->getStatusEnum() === PayrollPaymentStatus::CANCELLED;
    }

    /**
     * Пересчитать начисление за другой период (только для невыплаченного начисления).
     *
     * @param array<array-key, mixed>|null $breakdown
     */
    public function changePeriod(
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        PayrollAmount $amount,
        ?int $policyId = null,
        ?array $breakdown = null,
    ): void {
        if ($this->isPaid() || $this->isCancelled() || $this->hasPayouts()) {
            throw new InvalidArgumentException('Only calculated payroll can be changed.');
        }

        self::assertPeriod($periodStart, $periodEnd);

        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->recalculate($amount, $policyId, $breakdown);
    }

    /**
     * Пересчитать суммы/снимок расчёта для calculated-начисления.
     *
     * @param array<array-key, mixed>|null $breakdown
     */
    public function recalculate(PayrollAmount $amount, ?int $policyId, ?array $breakdown): void
    {
        if ($this->isPaid() || $this->isCancelled() || $this->hasPayouts()) {
            throw new InvalidArgumentException('Only calculated payroll can be recalculated.');
        }

        $this->applyAmount($amount);
        $this->currency = $amount->currency;
        $this->policyId = $policyId;
        $this->breakdown = $breakdown;
        $this->recalculatedAt = new DateTimeImmutable();
    }

    public function markPaid(DateTimeImmutable $paidAt, int $walletId, int $transactionId): void
    {
        if ($this->isPaid()) {
            throw new InvalidArgumentException('Payroll payment is already paid.');
        }

        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Cancelled payroll cannot be paid.');
        }

        $this->paidAt = $paidAt;
        $this->walletId = $walletId;
        $this->transactionId = $transactionId;
        $this->paidAmount = $this->getPayableAmount();
        $this->status = PayrollPaymentStatus::PAID->value;
    }

    public function cancel(): void
    {
        if ($this->isPaid() || $this->hasPayouts()) {
            throw new InvalidArgumentException('Paid payroll cannot be cancelled.');
        }

        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Payroll payment is already cancelled.');
        }

        $this->status = PayrollPaymentStatus::CANCELLED->value;
    }

    private function applyAmount(PayrollAmount $amount): void
    {
        $this->grossAmount = $amount->gross;
        $this->ndfl = $amount->ndfl;
        $this->contributions = $amount->contributions;
        $this->netAmount = $amount->net;
        $this->currency = $amount->currency;
    }
}