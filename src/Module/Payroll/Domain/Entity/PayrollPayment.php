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
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Wallet\Domain\Entity\Wallet;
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

    /** ISO 4217 — валюта начисления (валюта сотрудника на момент расчёта). */
    #[Column(type: 'string(3)')]
    private string $currency;

    /** calculated|paid|cancelled — см. PayrollPaymentStatus. */
    #[Column(type: 'string(16)', defaultValue: 'calculated')]
    private string $status = 'calculated';

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[RefersTo(target: Wallet::class, nullable: true, innerKey: 'wallet_id', fkAction: 'SET NULL')]
    private ?Wallet $wallet = null;

    #[RefersTo(target: Transaction::class, nullable: true, innerKey: 'transaction_id', fkAction: 'SET NULL')]
    private ?Transaction $transaction = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(Employee $employee, DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd, PayrollAmount $amount)
    {
        self::assertPeriod($periodStart, $periodEnd);

        $this->employee = $employee;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->currency = $amount->currency;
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

    public function getCurrency(): string
    {
        return $this->currency;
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

    public function getWallet(): ?Wallet
    {
        return $this->wallet;
    }

    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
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
     */
    public function changePeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd, PayrollAmount $amount): void
    {
        if ($this->isPaid() || $this->isCancelled()) {
            throw new InvalidArgumentException('Only calculated payroll can be changed.');
        }

        self::assertPeriod($periodStart, $periodEnd);

        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->applyAmount($amount);
    }

    public function markPaid(DateTimeImmutable $paidAt, Wallet $wallet, Transaction $transaction): void
    {
        if ($this->isPaid()) {
            throw new InvalidArgumentException('Payroll payment is already paid.');
        }

        if ($this->isCancelled()) {
            throw new InvalidArgumentException('Cancelled payroll cannot be paid.');
        }

        $this->paidAt = $paidAt;
        $this->wallet = $wallet;
        $this->transaction = $transaction;
        $this->status = PayrollPaymentStatus::PAID->value;
    }

    public function cancel(): void
    {
        if ($this->isPaid()) {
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
    }
}