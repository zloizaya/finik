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

use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use App\Module\Payroll\Domain\Enum\SickLeaveStatus;
use App\Module\Payroll\Domain\Exception\SickLeaveStatusConflictException;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationResult;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function in_array;
use function is_array;
use function mb_strlen;
use function trim;

/**
 * Больничный лист сотрудника: черновик с рассчитанным снимком, утверждение
 * и отмена. Доли работодателя и СФР хранятся раздельно; СФР — информационно.
 */
#[Entity(table: 'sick_leaves')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class SickLeave
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[RefersTo(target: Employee::class, innerKey: 'employee_id', fkAction: 'CASCADE')]
    private Employee $employee;

    #[Column(type: 'string(64)')]
    private string $certificateNumber;

    #[Column(type: 'date')]
    private DateTimeImmutable $issueDate;

    #[Column(type: 'date')]
    private DateTimeImmutable $startDate;

    #[Column(type: 'date')]
    private DateTimeImmutable $endDate;

    /** general_illness|work_injury|childcare|other — см. SickLeaveCause. */
    #[Column(type: 'string(32)')]
    private string $cause;

    /** draft|approved|cancelled — см. SickLeaveStatus. */
    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    /** Ручной доход за 1-й расчётный год (startYear − 2), null — авто из начислений. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualEarningsYear1Kopecks = null;

    /** Ручной доход за 2-й расчётный год (startYear − 1), null — авто из начислений. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $manualEarningsYear2Kopecks = null;

    /** Ручной страховой стаж в месяцах, null — из профиля сотрудника. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $insuranceExperienceMonthsOverride = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $policyId = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $breakdown = null;

    /** Доля работодателя (первые дни) в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $employerAmount = 0;

    /** Информационная доля СФР в копейках (в расходы работодателя не входит). */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $sfrAmount = 0;

    /** Общий НДФЛ с обеих частей. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $ndfl = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $ndflEmployer = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $ndflSfr = 0;

    /** Страховые взносы начислены только на долю работодателя. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $contributions = 0;

    /** К выплате работодателем: employerAmount − ndflEmployer. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $netAmount = 0;

    /** Информационная сумма СФР к выплате: sfrAmount − ndflSfr. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $netSfrAmount = 0;

    #[Column(type: 'integer', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        Employee $employee,
        string $certificateNumber,
        DateTimeImmutable $issueDate,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        SickLeaveCause|string $cause,
        ?int $manualEarningsYear1Kopecks = null,
        ?int $manualEarningsYear2Kopecks = null,
        ?int $insuranceExperienceMonthsOverride = null,
        ?int $createdByUserId = null,
    ) {
        $this->employee = $employee;
        $this->certificateNumber = self::assertCertificateNumber($certificateNumber);
        $this->issueDate = self::normalizeDate($issueDate);
        $this->startDate = self::normalizeDate($startDate);
        $this->endDate = self::normalizeDate($endDate);
        self::assertDateRange($this->startDate, $this->endDate);
        $this->cause = $cause instanceof SickLeaveCause ? $cause->value : SickLeaveCause::from($cause)->value;
        $this->manualEarningsYear1Kopecks = self::assertNullableNonNegative($manualEarningsYear1Kopecks, 'manualEarningsYear1Kopecks');
        $this->manualEarningsYear2Kopecks = self::assertNullableNonNegative($manualEarningsYear2Kopecks, 'manualEarningsYear2Kopecks');
        $this->insuranceExperienceMonthsOverride = self::assertNullableNonNegative($insuranceExperienceMonthsOverride, 'insuranceExperienceMonthsOverride');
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
            throw new InvalidArgumentException('Sick leave employee must be persisted.');
        }

        return $id;
    }

    public function getCertificateNumber(): string
    {
        return $this->certificateNumber;
    }

    public function getIssueDate(): DateTimeImmutable
    {
        return $this->issueDate;
    }

    public function getStartDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getCause(): string
    {
        return $this->cause;
    }

    public function getCauseEnum(): SickLeaveCause
    {
        return SickLeaveCause::from($this->cause);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusEnum(): SickLeaveStatus
    {
        return SickLeaveStatus::from($this->status);
    }

    public function getManualEarningsYear1Kopecks(): ?int
    {
        return $this->manualEarningsYear1Kopecks;
    }

    public function getManualEarningsYear2Kopecks(): ?int
    {
        return $this->manualEarningsYear2Kopecks;
    }

    public function getInsuranceExperienceMonthsOverride(): ?int
    {
        return $this->insuranceExperienceMonthsOverride;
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

    public function getEmployerAmount(): int
    {
        return $this->employerAmount;
    }

    public function getSfrAmount(): int
    {
        return $this->sfrAmount;
    }

    public function getGrossAmount(): int
    {
        return $this->employerAmount + $this->sfrAmount;
    }

    public function getNdfl(): int
    {
        return $this->ndfl;
    }

    public function getNdflEmployer(): int
    {
        return $this->ndflEmployer;
    }

    public function getNdflSfr(): int
    {
        return $this->ndflSfr;
    }

    public function getContributions(): int
    {
        return $this->contributions;
    }

    public function getNetAmount(): int
    {
        return $this->netAmount;
    }

    public function getNetSfrAmount(): int
    {
        return $this->netSfrAmount;
    }

    public function getTotalNetAmount(): int
    {
        return $this->netAmount + $this->netSfrAmount;
    }

    public function getCreatedByUserId(): ?int
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isDraft(): bool
    {
        return $this->getStatusEnum() === SickLeaveStatus::DRAFT;
    }

    public function isApproved(): bool
    {
        return $this->getStatusEnum() === SickLeaveStatus::APPROVED;
    }

    public function isCancelled(): bool
    {
        return $this->getStatusEnum() === SickLeaveStatus::CANCELLED;
    }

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

    /**
     * Сохранить/пересчитать снимок расчёта (только черновик).
     */
    public function applyCalculation(SickLeaveCalculationResult $result): void
    {
        $this->assertDraft('recalculated');
        $this->applyResult($result);
    }

    public function changeEmployee(Employee $employee): void
    {
        $this->assertDraft('changed');
        $this->employee = $employee;
    }

    public function changeCertificateNumber(string $certificateNumber): void
    {
        $this->assertDraft('changed');
        $this->certificateNumber = self::assertCertificateNumber($certificateNumber);
    }

    public function changeIssueDate(DateTimeImmutable $issueDate): void
    {
        $this->assertDraft('changed');
        $this->issueDate = self::normalizeDate($issueDate);
    }

    /**
     * Атомарно изменить границы больничного (обе даты проверяются вместе).
     */
    public function changePeriod(DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        $this->assertDraft('changed');
        $nextStart = self::normalizeDate($startDate);
        $nextEnd = self::normalizeDate($endDate);
        self::assertDateRange($nextStart, $nextEnd);
        $this->startDate = $nextStart;
        $this->endDate = $nextEnd;
    }

    public function changeCause(SickLeaveCause|string $cause): void
    {
        $this->assertDraft('changed');
        $this->cause = $cause instanceof SickLeaveCause ? $cause->value : SickLeaveCause::from($cause)->value;
    }

    public function changeManualEarnings(?int $year1Kopecks, ?int $year2Kopecks): void
    {
        $this->assertDraft('changed');
        $this->manualEarningsYear1Kopecks = self::assertNullableNonNegative($year1Kopecks, 'manualEarningsYear1Kopecks');
        $this->manualEarningsYear2Kopecks = self::assertNullableNonNegative($year2Kopecks, 'manualEarningsYear2Kopecks');
    }

    public function changeInsuranceExperienceMonthsOverride(?int $months): void
    {
        $this->assertDraft('changed');
        $this->insuranceExperienceMonthsOverride = self::assertNullableNonNegative($months, 'insuranceExperienceMonthsOverride');
    }

    /**
     * Утвердить черновик; в снимок добавляется информация об утверждении и
     * предупреждениях о пересечении с начислениями (без их пересчёта).
     *
     * @param array<string, mixed> $approvalMeta
     * @param list<string> $warnings
     */
    public function markApproved(array $approvalMeta, array $warnings): void
    {
        if (!$this->isDraft()) {
            throw SickLeaveStatusConflictException::notDraft($this->status, 'approved');
        }

        $breakdown = is_array($this->breakdown) ? $this->breakdown : [];
        $breakdown['approval'] = $approvalMeta;
        $existing = $this->getWarnings();
        foreach ($warnings as $warning) {
            if (!in_array($warning, $existing, true)) {
                $existing[] = $warning;
            }
        }
        $breakdown['warnings'] = $existing;
        $this->breakdown = $breakdown;
        $this->status = SickLeaveStatus::APPROVED->value;
    }

    /**
     * Добавить предупреждения, не меняя статус записи.
     *
     * @param list<string> $warnings
     */
    public function addWarnings(array $warnings): void
    {
        $breakdown = is_array($this->breakdown) ? $this->breakdown : [];
        $existing = $this->getWarnings();
        foreach ($warnings as $warning) {
            if (!in_array($warning, $existing, true)) {
                $existing[] = $warning;
            }
        }
        $breakdown['warnings'] = $existing;
        $this->breakdown = $breakdown;
    }


    /**
     * Отменить черновик или утверждённый больничный.
     *
     * @param array<string, mixed> $cancelMeta
     */
    public function markCancelled(array $cancelMeta): void
    {
        if ($this->isCancelled()) {
            throw SickLeaveStatusConflictException::alreadyCancelled();
        }

        $breakdown = is_array($this->breakdown) ? $this->breakdown : [];
        $breakdown['cancellation'] = $cancelMeta;
        $this->breakdown = $breakdown;
        $this->status = SickLeaveStatus::CANCELLED->value;
    }

    private function applyResult(SickLeaveCalculationResult $result): void
    {
        $this->policyId = $result->policyId;
        $this->breakdown = $result->breakdown;
        $this->employerAmount = $result->employerAmount;
        $this->sfrAmount = $result->sfrAmount;
        $this->ndfl = $result->ndfl;
        $this->ndflEmployer = $result->ndflEmployer;
        $this->ndflSfr = $result->ndflSfr;
        $this->contributions = $result->contributions;
        $this->netAmount = $result->netAmount;
        $this->netSfrAmount = $result->netSfrAmount;
    }

    private function assertDraft(string $action): void
    {
        if (!$this->isDraft()) {
            throw SickLeaveStatusConflictException::notDraft($this->status, $action);
        }
    }

    private static function assertCertificateNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 64) {
            throw new InvalidArgumentException('certificateNumber must be 1..64 characters.');
        }

        return $value;
    }

    private static function normalizeDate(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTime(0, 0, 0);
    }

    private static function assertDateRange(DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        if ($start > $end) {
            throw new InvalidArgumentException('Sick leave start date must not be later than end date.');
        }
    }

    private static function assertNullableNonNegative(?int $value, string $field): ?int
    {
        if ($value !== null && $value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }

        return $value;
    }
}
