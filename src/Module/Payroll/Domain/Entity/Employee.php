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

use App\Module\Payroll\Domain\Enum\EmployeeStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'employees')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Employee
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $fullName;

    #[Column(type: 'string(255)')]
    private string $position;

    #[Column(type: 'date')]
    private DateTimeImmutable $hireDate;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $terminationDate = null;

    /** Оклад в копейках в месяц. */
    #[Column(type: 'bigInteger')]
    private int $salary;

    /** ISO 4217: RUB, USD, … */
    #[Column(type: 'string(3)')]
    private string $currency;

    /** День выплаты зарплаты (1..31). */
    #[Column(type: 'integer', defaultValue: 10)]
    private int $paymentDay = 10;

    /** active|on_leave|terminated — см. EmployeeStatus. */
    #[Column(type: 'string(16)', defaultValue: 'active')]
    private string $status = 'active';

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    /** Системный пользователь (опциональная привязка). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $userId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $fullName,
        string $position,
        DateTimeImmutable $hireDate,
        int $salary,
        string $currency = 'RUB',
        int $paymentDay = 10,
        EmployeeStatus $status = EmployeeStatus::ACTIVE,
        ?int $legalEntityId = null,
        ?int $userId = null,
    ) {
        $this->fullName = self::assertName($fullName, 'Full name');
        $this->position = self::assertName($position, 'Position');
        $this->hireDate = $hireDate;
        $this->currency = self::assertCurrency($currency);
        $this->status = $status->value;
        $this->legalEntityId = $legalEntityId;
        $this->userId = $userId;
        $this->createdAt = new DateTimeImmutable();
        $this->changeSalary($salary);
        $this->changePaymentDay($paymentDay);
    }

    public static function assertName(string $value, string $field): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException($field . ' must not be empty.');
        }

        return $value;
    }

    public static function assertCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Currency must be a 3-letter ISO code.');
        }

        return $currency;
    }

    public static function assertPaymentDay(int $paymentDay): void
    {
        if ($paymentDay < 1 || $paymentDay > 31) {
            throw new InvalidArgumentException('Payment day must be between 1 and 31.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function getPosition(): string
    {
        return $this->position;
    }

    public function getHireDate(): DateTimeImmutable
    {
        return $this->hireDate;
    }

    public function getTerminationDate(): ?DateTimeImmutable
    {
        return $this->terminationDate;
    }

    public function getSalary(): int
    {
        return $this->salary;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getPaymentDay(): int
    {
        return $this->paymentDay;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function getStatusEnum(): EmployeeStatus
    {
        return EmployeeStatus::from($this->status);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isActive(): bool
    {
        return $this->getStatusEnum() === EmployeeStatus::ACTIVE;
    }

    public function isTerminated(): bool
    {
        return $this->getStatusEnum() === EmployeeStatus::TERMINATED;
    }

    public function changeProfile(
        ?string $fullName = null,
        ?string $position = null,
        ?int $salary = null,
        ?string $currency = null,
        ?int $paymentDay = null,
    ): void {
        if ($fullName !== null) {
            $this->fullName = self::assertName($fullName, 'Full name');
        }

        if ($position !== null) {
            $this->position = self::assertName($position, 'Position');
        }

        if ($salary !== null) {
            $this->changeSalary($salary);
        }

        if ($currency !== null) {
            $this->currency = self::assertCurrency($currency);
        }

        if ($paymentDay !== null) {
            $this->changePaymentDay($paymentDay);
        }
    }

    public function changeHireDate(DateTimeImmutable $hireDate): void
    {
        $this->hireDate = $hireDate;
    }

    public function changeSalary(int $salary): void
    {
        if ($salary <= 0) {
            throw new InvalidArgumentException('Salary must be positive.');
        }

        $this->salary = $salary;
    }

    public function changePaymentDay(int $paymentDay): void
    {
        self::assertPaymentDay($paymentDay);

        $this->paymentDay = $paymentDay;
    }

    public function changeStatus(EmployeeStatus $status): void
    {
        $this->status = $status->value;

        if ($status !== EmployeeStatus::TERMINATED) {
            $this->terminationDate = null;
        }
    }

    public function putOnLeave(): void
    {
        if ($this->isTerminated()) {
            throw new InvalidArgumentException('Terminated employee cannot go on leave.');
        }

        $this->status = EmployeeStatus::ON_LEAVE->value;
    }

    public function resume(): void
    {
        if ($this->isTerminated()) {
            throw new InvalidArgumentException('Terminated employee cannot be resumed.');
        }

        $this->status = EmployeeStatus::ACTIVE->value;
    }

    public function terminate(DateTimeImmutable $terminationDate): void
    {
        if ($terminationDate < $this->hireDate) {
            throw new InvalidArgumentException('Termination date must not be earlier than hire date.');
        }

        $this->terminationDate = $terminationDate;
        $this->status = EmployeeStatus::TERMINATED->value;
    }

    /**
     * Работал ли сотрудник в указанный период (пересечение с интервалом работы).
     *
     * Частичные месяцы не применяются: достаточно пересечения хотя бы с одним днём.
     */
    public function worksDuring(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): bool
    {
        if ($this->isTerminated()) {
            return false;
        }

        $start = $this->hireDate;
        $end = $this->terminationDate ?? new DateTimeImmutable('9999-12-31');

        return $start <= $periodEnd && $end >= $periodStart;
    }

    /**
     * Сколько календарных месяцев периода пересекается с работой сотрудника.
     * Встречается с датой приёма или увольнения — месяц учитывается целиком.
     */
    public function monthsInPeriod(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): int
    {
        if (!$this->worksDuring($periodStart, $periodEnd)) {
            return 0;
        }

        $from = $periodStart->format('Y-m') > $this->hireDate->format('Y-m')
            ? $periodStart
            : new DateTimeImmutable($this->hireDate->format('Y-m-01'));

        $terminationMonth = $this->terminationDate?->format('Y-m');
        $to = $terminationMonth === null || $periodEnd->format('Y-m') < $terminationMonth
            ? $periodEnd
            : new DateTimeImmutable($terminationMonth . '-01');

        if ($from > $to) {
            return 0;
        }

        return ((int) $to->format('Y') - (int) $from->format('Y')) * 12
            + ((int) $to->format('n') - (int) $from->format('n'))
            + 1;
    }
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function changeUser(?int $userId): void
    {
        $this->userId = $userId;
    }
}