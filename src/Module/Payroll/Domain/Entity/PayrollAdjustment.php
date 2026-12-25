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

use App\Module\Payroll\Domain\Enum\PayrollAdjustmentKind;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Разовое начисление/удержание к зарплате за месяц (премия, удержание, прочее).
 *
 * `amount` всегда положительный в копейках; знак задаёт kind:
 * bonus/other увеличивают gross, deduction уменьшает. Флаги taxable и
 * contributionBase определяют включение в базы НДФЛ и страховых взносов.
 */
#[Entity(table: 'payroll_adjustments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PayrollAdjustment
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    #[Column(type: 'date')]
    private DateTimeImmutable $period;

    /** bonus|deduction|other — см. PayrollAdjustmentKind. */
    #[Column(type: 'string(16)')]
    private string $kind;

    /** Сумма в копейках, строго > 0. */
    #[Column(type: 'bigInteger')]
    private int $amount;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $taxable = true;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $contributionBase = true;

    #[Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $authorUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $employeeId,
        DateTimeImmutable $period,
        PayrollAdjustmentKind|string $kind,
        int $amount,
        bool $taxable = true,
        bool $contributionBase = true,
        ?string $comment = null,
        ?int $authorUserId = null,
    ) {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Employee id must be positive.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Adjustment amount must be positive.');
        }
        $this->employeeId = $employeeId;
        $this->period = $period->setTime(0, 0, 0);
        $this->kind = $kind instanceof PayrollAdjustmentKind ? $kind->value : PayrollAdjustmentKind::from($kind)->value;
        $this->amount = $amount;
        $this->taxable = $taxable;
        $this->contributionBase = $contributionBase;
        $this->comment = self::normalizeComment($comment);
        $this->authorUserId = $authorUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployeeId(): int
    {
        return $this->employeeId;
    }

    public function getPeriod(): DateTimeImmutable
    {
        return $this->period;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getKindEnum(): PayrollAdjustmentKind
    {
        return PayrollAdjustmentKind::from($this->kind);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function isTaxable(): bool
    {
        return $this->taxable;
    }

    public function isContributionBase(): bool
    {
        return $this->contributionBase;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getAuthorUserId(): ?int
    {
        return $this->authorUserId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** Знаковое влияние на gross: bonus/other > 0, deduction < 0. */
    public function getSignedAmount(): int
    {
        return $this->getKindEnum() === PayrollAdjustmentKind::DEDUCTION ? -$this->amount : $this->amount;
    }

    public function changeEmployee(int $employeeId): void
    {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Employee id must be positive.');
        }

        $this->employeeId = $employeeId;
    }

    public function changePeriod(DateTimeImmutable $period): void
    {
        $this->period = $period->setTime(0, 0, 0);
    }

    public function changeKind(string|PayrollAdjustmentKind $kind): void
    {
        $this->kind = $kind instanceof PayrollAdjustmentKind ? $kind->value : PayrollAdjustmentKind::from($kind)->value;
    }

    public function changeAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Adjustment amount must be positive.');
        }
        $this->amount = $amount;
    }

    public function changeFlags(bool $taxable, bool $contributionBase): void
    {
        $this->taxable = $taxable;
        $this->contributionBase = $contributionBase;
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = self::normalizeComment($comment);
    }

    private static function normalizeComment(?string $comment): ?string
    {
        if ($comment === null) {
            return null;
        }
        $comment = trim($comment);

        return $comment === '' ? null : $comment;
    }
}
