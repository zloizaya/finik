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
use App\Module\Payroll\Domain\Enum\NdflPayer;
use App\Module\Payroll\Domain\Enum\PayoutFrequency;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function filter_var;
use function mb_strlen;
use function trim;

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

    /** Контактный телефон в формате +7XXXXXXXXXX. */
    #[Column(type: 'string(32)', nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $email = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $birthDate = null;

    /** Руководитель — другой сотрудник. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $managerId = null;

    /** Характер занятости (полная, частичная, договор). */
    #[Column(type: 'string(32)', nullable: true)]
    private ?string $employmentType = null;

    /** График работы. */
    #[Column(type: 'string(64)', nullable: true)]
    private ?string $schedule = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $probationEndDate = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $address = null;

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

    /** company|employee — кто уплачивает НДФЛ. */
    #[Column(type: 'string(16)', defaultValue: 'company')]
    private string $ndflPayer = 'company';

    /** monthly|twice_monthly|weekly — периодичность выплат. */
    #[Column(type: 'string(16)', defaultValue: 'monthly')]
    private string $payoutFrequency = 'monthly';

    /** Второй день месяца для выплат дважды в месяц (1..31). */
    #[Column(name: 'payment_day_2', type: 'integer', nullable: true)]
    private ?int $paymentDay2 = null;

    /** День недели для еженедельных выплат (1=пн..7=вс). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $paymentWeekday = null;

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
        ?string $ndflPayer = null,
        ?string $payoutFrequency = null,
        ?int $paymentDay2 = null,
        ?int $paymentWeekday = null,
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
        $this->setPayrollSettings(
            $ndflPayer ?? NdflPayer::COMPANY->value,
            $payoutFrequency ?? PayoutFrequency::MONTHLY->value,
            $paymentDay,
            $paymentDay2,
            $paymentWeekday,
        );
    }

    public static function assertName(string $value, string $field): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException($field . ' must not be empty.');
        }

        return $value;
    }

    public static function assertPhone(?string $phone): ?string
    {
        $phone = $phone === null ? null : trim($phone);

        if ($phone === null || $phone === '') {
            return null;
        }

        if (preg_match('/^\+7\d{10}$/', $phone) !== 1) {
            throw new InvalidArgumentException('Phone must match +7XXXXXXXXXX.');
        }

        return $phone;
    }

    public static function assertEmail(?string $email): ?string
    {
        $email = $email === null ? null : trim($email);

        if ($email === null || $email === '') {
            return null;
        }

        if (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email is invalid.');
        }

        return $email;
    }

    public static function assertOptionalText(?string $value, string $field, int $maxLength): ?string
    {
        $value = $value === null ? null : trim($value);

        if ($value === null || $value === '') {
            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException($field . ' must not exceed ' . $maxLength . ' characters.');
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

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function changePhone(?string $phone): void
    {
        $this->phone = self::assertPhone($phone);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function changeEmail(?string $email): void
    {
        $this->email = self::assertEmail($email);
    }

    public function getBirthDate(): ?DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function changeBirthDate(?DateTimeImmutable $birthDate): void
    {
        if ($birthDate !== null && $birthDate >= new DateTimeImmutable('today')) {
            throw new InvalidArgumentException('Birth date must be in the past.');
        }

        $this->birthDate = $birthDate;
    }

    public function getManagerId(): ?int
    {
        return $this->managerId;
    }

    public function changeManagerId(?int $managerId): void
    {
        if ($managerId !== null && $managerId <= 0) {
            throw new InvalidArgumentException('Manager ID must be a positive integer.');
        }

        $this->managerId = $managerId;
    }

    public function getEmploymentType(): ?string
    {
        return $this->employmentType;
    }

    public function changeEmploymentType(?string $employmentType): void
    {
        $this->employmentType = self::assertOptionalText($employmentType, 'Employment type', 32);
    }

    public function getSchedule(): ?string
    {
        return $this->schedule;
    }

    public function changeSchedule(?string $schedule): void
    {
        $this->schedule = self::assertOptionalText($schedule, 'Schedule', 64);
    }

    public function getProbationEndDate(): ?DateTimeImmutable
    {
        return $this->probationEndDate;
    }

    public function changeProbationEndDate(?DateTimeImmutable $probationEndDate): void
    {
        $this->probationEndDate = $probationEndDate;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function changeAddress(?string $address): void
    {
        $this->address = self::assertOptionalText($address, 'Address', 255);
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

    public function getNdflPayer(): string
    {
        return $this->ndflPayer;
    }

    public function getPayoutFrequency(): string
    {
        return $this->payoutFrequency;
    }

    public function getPaymentDay2(): ?int
    {
        return $this->paymentDay2;
    }

    public function getPaymentWeekday(): ?int
    {
        return $this->paymentWeekday;
    }

    public function isSelfNdflPayer(): bool
    {
        return $this->ndflPayer === NdflPayer::EMPLOYEE->value;
    }

    /**
     * Установить настройки НДФЛ и графика выплат с валидацией комбинации.
     */
    public function setPayrollSettings(
        string $ndflPayer,
        string $payoutFrequency,
        int $paymentDay,
        ?int $paymentDay2,
        ?int $paymentWeekday,
    ): void {
        if (NdflPayer::tryFrom($ndflPayer) === null) {
            throw new InvalidArgumentException('NDFL payer must be company or employee.');
        }
        $frequency = PayoutFrequency::tryFrom($payoutFrequency);
        if ($frequency === null) {
            throw new InvalidArgumentException('Payout frequency must be monthly, twice_monthly or weekly.');
        }
        self::assertPaymentDay($paymentDay);

        if ($frequency === PayoutFrequency::TWICE_MONTHLY) {
            if ($paymentDay2 === null || $paymentDay2 < 1 || $paymentDay2 > 31) {
                throw new InvalidArgumentException('Second payment day must be between 1 and 31 for twice-monthly payouts.');
            }
            if ($paymentDay2 === $paymentDay) {
                throw new InvalidArgumentException('Payment days must be different for twice-monthly payouts.');
            }
            $paymentWeekday = null;
        } elseif ($frequency === PayoutFrequency::WEEKLY) {
            if ($paymentWeekday === null || $paymentWeekday < 1 || $paymentWeekday > 7) {
                throw new InvalidArgumentException('Payment weekday must be between 1 and 7 for weekly payouts.');
            }
            $paymentDay2 = null;
        } else {
            $paymentDay2 = null;
            $paymentWeekday = null;
        }

        $this->ndflPayer = $ndflPayer;
        $this->payoutFrequency = $payoutFrequency;
        $this->paymentDay = $paymentDay;
        $this->paymentDay2 = $paymentDay2;
        $this->paymentWeekday = $paymentWeekday;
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
     * Уволенный сотрудник считается работавшим в месяце увольнения, если дата
     * увольнения не раньше начала периода — это нужно для пропорционального
     * расчёта за неполный месяц. Если дата увольнения раньше периода — не работал.
     */
    public function worksDuring(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): bool
    {
        $start = $this->hireDate;
        $end = $this->terminationDate ?? new DateTimeImmutable('9999-12-31');

        if ($this->isTerminated() && $end < $periodStart) {
            return false;
        }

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