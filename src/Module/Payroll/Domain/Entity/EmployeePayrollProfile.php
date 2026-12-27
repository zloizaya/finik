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

use App\Module\Payroll\Domain\Enum\TaxResidency;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function mb_strlen;
use function trim;

/**
 * Налоговый/страховой профиль сотрудника для расчёта ФОТ.
 *
 * Один профиль на сотрудника (уникальный employee_id). Отсутствие строки
 * означает значения по умолчанию (резидент, тариф default, вычет 0).
 */
#[Entity(table: 'employee_payroll_profiles')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class EmployeePayrollProfile
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $employeeId;

    /** resident|non_resident — см. TaxResidency. */
    #[Column(type: 'string(16)', defaultValue: 'resident')]
    private string $taxResidency = 'resident';

    #[Column(type: 'integer', defaultValue: 0)]
    private int $insuranceExperienceMonths = 0;

    /** Коэффициент района в базисных пунктах (10000 = 1.0), null — из политики. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $districtCoefficientBps = null;

    #[Column(type: 'string(32)', defaultValue: 'default')]
    private string $contributionTariffCode = 'default';

    /** Ежемесячный НДФЛ-вычет в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $monthlyNdflDeduction = 0;

    /** Региональный МРОТ в копейках (необязательный override). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $regionalMrotKopecks = null;

    /** Процент KPI от won-сделок: 0 — выключен, 10000 = 100 %. */
    #[Column(type: 'integer', defaultValue: 0)]
    private int $dealKpiRateBps = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $employeeId,
        TaxResidency|string $taxResidency = TaxResidency::RESIDENT,
        int $insuranceExperienceMonths = 0,
        ?int $districtCoefficientBps = null,
        string $contributionTariffCode = 'default',
        int $monthlyNdflDeduction = 0,
        ?int $regionalMrotKopecks = null,
        int $dealKpiRateBps = 0,
    ) {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Employee id must be positive.');
        }
        $this->employeeId = $employeeId;
        $this->taxResidency = $taxResidency instanceof TaxResidency ? $taxResidency->value : TaxResidency::from($taxResidency)->value;
        $this->insuranceExperienceMonths = self::assertNonNegative($insuranceExperienceMonths, 'insuranceExperienceMonths');
        $this->districtCoefficientBps = self::assertCoefficient($districtCoefficientBps);
        $this->contributionTariffCode = self::assertTariffCode($contributionTariffCode);
        $this->monthlyNdflDeduction = self::assertNonNegative($monthlyNdflDeduction, 'monthlyNdflDeduction');
        $this->regionalMrotKopecks = $regionalMrotKopecks === null ? null : self::assertNonNegative($regionalMrotKopecks, 'regionalMrotKopecks');
        $this->dealKpiRateBps = self::assertDealKpiRate($dealKpiRateBps);
        $this->createdAt = new DateTimeImmutable();
    }

    public static function defaultsForEmployee(int $employeeId): self
    {
        return new self($employeeId);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployeeId(): int
    {
        return $this->employeeId;
    }

    public function getTaxResidency(): string
    {
        return $this->taxResidency;
    }

    public function getTaxResidencyEnum(): TaxResidency
    {
        return TaxResidency::from($this->taxResidency);
    }

    public function getInsuranceExperienceMonths(): int
    {
        return $this->insuranceExperienceMonths;
    }

    public function getDistrictCoefficientBps(): ?int
    {
        return $this->districtCoefficientBps;
    }

    public function getContributionTariffCode(): string
    {
        return $this->contributionTariffCode;
    }

    public function getMonthlyNdflDeduction(): int
    {
        return $this->monthlyNdflDeduction;
    }

    public function getRegionalMrotKopecks(): ?int
    {
        return $this->regionalMrotKopecks;
    }

    public function getDealKpiRateBps(): int
    {
        return $this->dealKpiRateBps;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeTaxResidency(string|TaxResidency $residency): void
    {
        $this->taxResidency = $residency instanceof TaxResidency ? $residency->value : TaxResidency::from($residency)->value;
    }

    public function changeInsuranceExperienceMonths(int $months): void
    {
        $this->insuranceExperienceMonths = self::assertNonNegative($months, 'insuranceExperienceMonths');
    }

    public function changeDistrictCoefficientBps(?int $bps): void
    {
        $this->districtCoefficientBps = self::assertCoefficient($bps);
    }

    public function changeContributionTariffCode(string $code): void
    {
        $this->contributionTariffCode = self::assertTariffCode($code);
    }

    public function changeMonthlyNdflDeduction(int $kopecks): void
    {
        $this->monthlyNdflDeduction = self::assertNonNegative($kopecks, 'monthlyNdflDeduction');
    }

    public function changeRegionalMrotKopecks(?int $kopecks): void
    {
        $this->regionalMrotKopecks = $kopecks === null ? null : self::assertNonNegative($kopecks, 'regionalMrotKopecks');
    }

    public function changeDealKpiRateBps(int $bps): void
    {
        $this->dealKpiRateBps = self::assertDealKpiRate($bps);
    }

    private static function assertNonNegative(int $value, string $field): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException($field . ' must be non-negative.');
        }

        return $value;
    }

    private static function assertDealKpiRate(int $bps): int
    {
        if ($bps < 0 || $bps > 10000) {
            throw new InvalidArgumentException('dealKpiRateBps must be between 0 and 10000.');
        }

        return $bps;
    }

    private static function assertCoefficient(?int $bps): ?int
    {
        if ($bps === null) {
            return null;
        }
        if ($bps < 1 || $bps > 100000) {
            throw new InvalidArgumentException('districtCoefficientBps must be between 1 and 100000.');
        }

        return $bps;
    }

    private static function assertTariffCode(string $code): string
    {
        $code = trim($code);
        if ($code === '' || mb_strlen($code) > 32) {
            throw new InvalidArgumentException('contributionTariffCode must be 1..32 characters.');
        }

        return $code;
    }
}
