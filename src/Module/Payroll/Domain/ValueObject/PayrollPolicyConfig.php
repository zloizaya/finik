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

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use App\Module\Payroll\Domain\Exception\PayrollPolicyInvalidException;

use function array_is_list;
use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;
use function trim;
use function usort;

/**
 * Конфигурация эффективной политики ФОТ.
 *
 * Все суммы — копейки, ставки — базисные пункты (basis points, 10000 = 100 %).
 * Никаких float: JSON-конфиг нормализуется в int-структуры.
 *
 * @psalm-immutable
 */
final readonly class PayrollPolicyConfig
{
    /**
     * @param list<array{upToKopecks: int|null, rateBps: int}> $ndflBrackets
     * @param list<array{code: string, withinLimitBps: int, aboveLimitBps: int}> $contributionTariffs
     * @param list<array{year: int, limitKopecks: int}> $sickLeaveBaseLimits
     * @param list<array{maxExperienceMonths: int|null, rateBps: int}> $sickLeaveExperienceRules
     * @param array<string, int> $sickLeaveCauseRatesBps
     */
    public function __construct(
        public array $ndflBrackets,
        public int $contributionBaseLimitKopecks,
        public array $contributionTariffs,
        public int $mrotKopecks = 0,
        public int $districtCoefficientBps = 10000,
        public int $nonResidentNdflBps = 3000,
        public int $sickLeaveEmployerPaidDays = 3,
        public ?int $sickLeaveMonthlyReferenceLimitKopecks = null,
        public array $sickLeaveBaseLimits = [],
        public array $sickLeaveExperienceRules = [
            ['maxExperienceMonths' => 59, 'rateBps' => 6000],
            ['maxExperienceMonths' => 95, 'rateBps' => 8000],
            ['maxExperienceMonths' => null, 'rateBps' => 10000],
        ],
        public array $sickLeaveCauseRatesBps = [
            'work_injury' => 10000,
            'childcare' => 10000,
        ],
        /** @var list<string> */
        public array $vacationExcludedLineCodes = ['sick_leave_employer', 'vacation'],
        /** @var list<int> */
        public array $vacationExcludedPaymentIds = [],
        /** @var list<array{from: string, to: string}> */
        public array $vacationExcludedPeriods = [],
        public int $vacationAverageMonths = 12,
        /** 29.3 дня в десятых (293 = 29,3). */
        public int $vacationAverageDaysTenths = 293,
        public int $maternityDaysDefault = 140,
        public int $maternityDaysComplicated = 156,
        public int $maternityDaysMultiple = 194,
        /** @var list<array{year: int, limitKopecks: int}> */
        public array $benefitBaseLimits = [],
        public int $benefitDenominatorDays = 730,
        public int $childcareRateBps = 4000,
        public int $childcareMinFirstKopecks = 0,
        public int $childcareMinSecondKopecks = 0,
        public int $childcareMaxKopecks = 0,
        public int $severanceAverageMonths = 12,
        public int $severanceDefaultDays = 30,
        public int $severanceDefaultMultiplierBps = 10000,
        public int $severanceExemptMonths = 3,
        public ?int $severanceExemptLimitKopecks = null,
        public int $annualVacationDays = 28,
        public int $enforcementMaxWithholdingBps = 5000,
        public int $enforcementMaxWithholdingArrearsBps = 7000,
        public bool $benefitEmployerNdflTaxable = true,
        public bool $benefitEmployerContributionBase = true,
        /** @var array<string, string> */
        public array $ndflIncomeCodes = [
            'salary' => '2000',
            'vacation' => '2012',
            'vacation_compensation' => '2012',
            'severance' => '2000',
            'benefit_maternity' => '2300',
            'benefit_childcare' => '2300',
            'benefit_other' => '2300',
        ],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $brackets = self::parseBrackets($data['ndflBrackets'] ?? null);
        $tariffs = self::parseTariffs($data['contributionTariffs'] ?? null);
        $limit = self::requireNonNegativeInt($data, 'contributionBaseLimitKopecks');
        $mrot = self::optionalNonNegativeInt($data, 'mrotKopecks', 0);
        $coefficient = self::optionalPositiveInt($data, 'districtCoefficientBps', 10000);
        $nonResident = self::optionalRateBps($data, 'nonResidentNdflBps', 3000);
        $sickDays = self::optionalBoundedInt($data, 'sickLeaveEmployerPaidDays', 3, 0, 30);
        $sickLimit = self::optionalNullableNonNegativeInt($data, 'sickLeaveMonthlyReferenceLimitKopecks');
        $sickBaseLimits = array_key_exists('sickLeaveBaseLimits', $data) && $data['sickLeaveBaseLimits'] !== null
            ? self::parseSickLeaveBaseLimits($data['sickLeaveBaseLimits'])
            : [];
        $sickExperienceRules = array_key_exists('sickLeaveExperienceRules', $data) && $data['sickLeaveExperienceRules'] !== null
            ? self::parseSickLeaveExperienceRules($data['sickLeaveExperienceRules'])
            : [
                ['maxExperienceMonths' => 59, 'rateBps' => 6000],
                ['maxExperienceMonths' => 95, 'rateBps' => 8000],
                ['maxExperienceMonths' => null, 'rateBps' => 10000],
            ];
        $sickCauseRates = array_key_exists('sickLeaveCauseRatesBps', $data) && $data['sickLeaveCauseRatesBps'] !== null
            ? self::parseSickLeaveCauseRates($data['sickLeaveCauseRatesBps'])
            : ['work_injury' => 10000, 'childcare' => 10000];

        $vacationExcludedLineCodes = array_key_exists('vacationExcludedLineCodes', $data) && $data['vacationExcludedLineCodes'] !== null
            ? self::parseStringList($data['vacationExcludedLineCodes'], 'vacationExcludedLineCodes', 64)
            : ['sick_leave_employer', 'vacation'];
        $vacationExcludedPaymentIds = array_key_exists('vacationExcludedPaymentIds', $data) && $data['vacationExcludedPaymentIds'] !== null
            ? self::parseIntList($data['vacationExcludedPaymentIds'], 'vacationExcludedPaymentIds')
            : [];
        $vacationExcludedPeriods = array_key_exists('vacationExcludedPeriods', $data) && $data['vacationExcludedPeriods'] !== null
            ? self::parseDateRanges($data['vacationExcludedPeriods'], 'vacationExcludedPeriods')
            : [];
        $benefitBaseLimits = array_key_exists('benefitBaseLimits', $data) && $data['benefitBaseLimits'] !== null
            ? self::parseSickLeaveBaseLimits($data['benefitBaseLimits'], 'benefitBaseLimits')
            : [];
        $ndflIncomeCodes = self::parseNdflIncomeCodes($data['ndflIncomeCodes'] ?? null);

        return new self(
            $brackets,
            $limit,
            $tariffs,
            $mrot,
            $coefficient,
            $nonResident,
            $sickDays,
            $sickLimit,
            $sickBaseLimits,
            $sickExperienceRules,
            $sickCauseRates,
            $vacationExcludedLineCodes,
            $vacationExcludedPaymentIds,
            $vacationExcludedPeriods,
            self::optionalBoundedInt($data, 'vacationAverageMonths', 12, 1, 36),
            self::optionalBoundedInt($data, 'vacationAverageDaysTenths', 293, 1, 10000),
            self::optionalBoundedInt($data, 'maternityDaysDefault', 140, 1, 365),
            self::optionalBoundedInt($data, 'maternityDaysComplicated', 156, 1, 365),
            self::optionalBoundedInt($data, 'maternityDaysMultiple', 194, 1, 365),
            $benefitBaseLimits,
            self::optionalBoundedInt($data, 'benefitDenominatorDays', 730, 1, 3660),
            self::optionalRateBps($data, 'childcareRateBps', 4000),
            self::optionalNonNegativeInt($data, 'childcareMinFirstKopecks', 0),
            self::optionalNonNegativeInt($data, 'childcareMinSecondKopecks', 0),
            self::optionalNonNegativeInt($data, 'childcareMaxKopecks', 0),
            self::optionalBoundedInt($data, 'severanceAverageMonths', 12, 1, 36),
            self::optionalBoundedInt($data, 'severanceDefaultDays', 30, 1, 365),
            self::optionalBoundedInt($data, 'severanceDefaultMultiplierBps', 10000, 1, 100000),
            self::optionalBoundedInt($data, 'severanceExemptMonths', 3, 0, 12),
            self::optionalNullableNonNegativeInt($data, 'severanceExemptLimitKopecks'),
            self::optionalBoundedInt($data, 'annualVacationDays', 28, 0, 365),
            self::optionalBoundedInt($data, 'enforcementMaxWithholdingBps', 5000, 0, 10000),
            self::optionalBoundedInt($data, 'enforcementMaxWithholdingArrearsBps', 7000, 0, 10000),
            self::optionalBool($data, 'benefitEmployerNdflTaxable', true),
            self::optionalBool($data, 'benefitEmployerContributionBase', true),
            $ndflIncomeCodes,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ndflBrackets' => $this->ndflBrackets,
            'contributionBaseLimitKopecks' => $this->contributionBaseLimitKopecks,
            'contributionTariffs' => $this->contributionTariffs,
            'mrotKopecks' => $this->mrotKopecks,
            'districtCoefficientBps' => $this->districtCoefficientBps,
            'nonResidentNdflBps' => $this->nonResidentNdflBps,
            'sickLeaveEmployerPaidDays' => $this->sickLeaveEmployerPaidDays,
            'sickLeaveMonthlyReferenceLimitKopecks' => $this->sickLeaveMonthlyReferenceLimitKopecks,
            'sickLeaveBaseLimits' => $this->sickLeaveBaseLimits,
            'sickLeaveExperienceRules' => $this->sickLeaveExperienceRules,
            'sickLeaveCauseRatesBps' => $this->sickLeaveCauseRatesBps,
            'vacationExcludedLineCodes' => $this->vacationExcludedLineCodes,
            'vacationExcludedPaymentIds' => $this->vacationExcludedPaymentIds,
            'vacationExcludedPeriods' => $this->vacationExcludedPeriods,
            'vacationAverageMonths' => $this->vacationAverageMonths,
            'vacationAverageDaysTenths' => $this->vacationAverageDaysTenths,
            'maternityDaysDefault' => $this->maternityDaysDefault,
            'maternityDaysComplicated' => $this->maternityDaysComplicated,
            'maternityDaysMultiple' => $this->maternityDaysMultiple,
            'benefitBaseLimits' => $this->benefitBaseLimits,
            'benefitDenominatorDays' => $this->benefitDenominatorDays,
            'childcareRateBps' => $this->childcareRateBps,
            'childcareMinFirstKopecks' => $this->childcareMinFirstKopecks,
            'childcareMinSecondKopecks' => $this->childcareMinSecondKopecks,
            'childcareMaxKopecks' => $this->childcareMaxKopecks,
            'severanceAverageMonths' => $this->severanceAverageMonths,
            'severanceDefaultDays' => $this->severanceDefaultDays,
            'severanceDefaultMultiplierBps' => $this->severanceDefaultMultiplierBps,
            'severanceExemptMonths' => $this->severanceExemptMonths,
            'severanceExemptLimitKopecks' => $this->severanceExemptLimitKopecks,
            'annualVacationDays' => $this->annualVacationDays,
            'enforcementMaxWithholdingBps' => $this->enforcementMaxWithholdingBps,
            'enforcementMaxWithholdingArrearsBps' => $this->enforcementMaxWithholdingArrearsBps,
            'benefitEmployerNdflTaxable' => $this->benefitEmployerNdflTaxable,
            'benefitEmployerContributionBase' => $this->benefitEmployerContributionBase,
            'ndflIncomeCodes' => $this->ndflIncomeCodes,
        ];
    }

    public function benefitBaseLimitForYear(int $year): ?int
    {
        foreach ($this->benefitBaseLimits as $limit) {
            if ($limit['year'] === $year) {
                return $limit['limitKopecks'];
            }
        }

        return $this->sickLeaveBaseLimitForYear($year);
    }

    public function incomeCodeFor(string $key): string
    {
        return $this->ndflIncomeCodes[$key] ?? '2000';
    }

    /** Предельная база доходов за конкретный расчётный год (null — без предела). */
    public function sickLeaveBaseLimitForYear(int $year): ?int
    {
        foreach ($this->sickLeaveBaseLimits as $limit) {
            if ($limit['year'] === $year) {
                return $limit['limitKopecks'];
            }
        }

        return null;
    }

    /** Процент пособия по страховому стажу в месяцах (базисные пункты). */
    public function sickLeaveRateForExperience(int $months): int
    {
        $months = max(0, $months);
        foreach ($this->sickLeaveExperienceRules as $rule) {
            if ($rule['maxExperienceMonths'] === null || $months <= $rule['maxExperienceMonths']) {
                return $rule['rateBps'];
            }
        }

        return 10000;
    }

    /** Процент пособия по причине нетрудоспособности (null — по стажу). */
    public function sickLeaveCauseRateBps(SickLeaveCause $cause): ?int
    {
        return $this->sickLeaveCauseRatesBps[$cause->value] ?? null;
    }

    /**
     * @return array{code: string, withinLimitBps: int, aboveLimitBps: int}
     */
    public function tariff(?string $code): array
    {
        $code = $code === null || trim($code) === '' ? 'default' : trim($code);

        foreach ($this->contributionTariffs as $tariff) {
            if ($tariff['code'] === $code) {
                return $tariff;
            }
        }

        foreach ($this->contributionTariffs as $tariff) {
            if ($tariff['code'] === 'default') {
                return $tariff;
            }
        }

        return $this->contributionTariffs[0];
    }

    public function hasTariff(string $code): bool
    {
        foreach ($this->contributionTariffs as $tariff) {
            if ($tariff['code'] === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $raw
     * @return list<array{upToKopecks: int|null, rateBps: int}>
     */
    private static function parseBrackets(mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException('config.ndflBrackets must be a non-empty list.');
        }

        $result = [];
        $previousLimit = 0;
        $hasUnlimited = false;

        foreach ($raw as $index => $bracket) {
            if (!is_array($bracket)) {
                throw new PayrollPolicyInvalidException(sprintf('config.ndflBrackets[%d] must be an object.', $index));
            }

            if ($hasUnlimited) {
                throw new PayrollPolicyInvalidException('config.ndflBrackets: unlimited bracket must be the last one.');
            }

            if (!array_key_exists('upToKopecks', $bracket)) {
                throw new PayrollPolicyInvalidException(sprintf('config.ndflBrackets[%d].upToKopecks is required.', $index));
            }

            $upToRaw = $bracket['upToKopecks'];
            if ($upToRaw === null) {
                $upTo = null;
                $hasUnlimited = true;
            } elseif (is_int($upToRaw) && $upToRaw > $previousLimit) {
                $upTo = $upToRaw;
                $previousLimit = $upToRaw;
            } else {
                throw new PayrollPolicyInvalidException(sprintf(
                    'config.ndflBrackets[%d].upToKopecks must be null or an increasing positive integer.',
                    $index,
                ));
            }

            $rate = self::requireRateBps($bracket, 'rateBps', sprintf('config.ndflBrackets[%d]', $index));
            $result[] = ['upToKopecks' => $upTo, 'rateBps' => $rate];
        }

        if (!$hasUnlimited) {
            throw new PayrollPolicyInvalidException('config.ndflBrackets must end with an unlimited bracket (upToKopecks: null).');
        }

        return $result;
    }

    /**
     * @param mixed $raw
     * @return list<array{code: string, withinLimitBps: int, aboveLimitBps: int}>
     */
    private static function parseTariffs(mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException('config.contributionTariffs must be a non-empty list.');
        }

        $result = [];
        $seen = [];

        foreach ($raw as $index => $tariff) {
            if (!is_array($tariff)) {
                throw new PayrollPolicyInvalidException(sprintf('config.contributionTariffs[%d] must be an object.', $index));
            }

            $codeRaw = $tariff['code'] ?? null;
            if (!is_string($codeRaw) || trim($codeRaw) === '' || mb_strlen(trim($codeRaw)) > 32) {
                throw new PayrollPolicyInvalidException(sprintf('config.contributionTariffs[%d].code is invalid.', $index));
            }
            $code = trim($codeRaw);
            if (isset($seen[$code])) {
                throw new PayrollPolicyInvalidException(sprintf('config.contributionTariffs: duplicate code "%s".', $code));
            }
            $seen[$code] = true;

            $within = self::requireRateBps($tariff, 'withinLimitBps', sprintf('config.contributionTariffs[%d]', $index));
            $above = self::requireRateBps($tariff, 'aboveLimitBps', sprintf('config.contributionTariffs[%d]', $index));
            $result[] = ['code' => $code, 'withinLimitBps' => $within, 'aboveLimitBps' => $above];
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function requireRateBps(array $data, string $key, string $path): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value) || $value < 0 || $value > 10000) {
            throw new PayrollPolicyInvalidException(sprintf('%s.%s must be an integer between 0 and 10000.', $path, $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function requireNonNegativeInt(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value) || $value < 0) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a non-negative integer.', $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalNonNegativeInt(array $data, string $key, int $default): int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        return self::requireNonNegativeInt($data, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalPositiveInt(array $data, string $key, int $default): int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        $value = $data[$key];
        if (!is_int($value) || $value < 1 || $value > 100000) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be an integer between 1 and 100000.', $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalRateBps(array $data, string $key, int $default): int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        return self::requireRateBps($data, $key, 'config');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalBoundedInt(array $data, string $key, int $default, int $min, int $max): int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        $value = $data[$key];
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be an integer between %d and %d.', $key, $min, $max));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalNullableNonNegativeInt(array $data, string $key): ?int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }

        $value = $data[$key];
        if (!is_int($value) || $value < 0) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be null or a non-negative integer.', $key));
        }

        return $value;
    }

    /**
     * @return list<array{year: int, limitKopecks: int}>
     */
    private static function parseSickLeaveBaseLimits(mixed $raw, string $field = 'sickLeaveBaseLimits'): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a list.', $field));
        }

        $result = [];
        $seen = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s[%d] must be an object.', $field, $index));
            }
            $year = $item['year'] ?? null;
            $limit = $item['limitKopecks'] ?? null;
            if (!is_int($year) || $year < 2000 || $year > 2200) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s[%d].year must be between 2000 and 2200.', $field, $index));
            }
            if (!is_int($limit) || $limit < 0) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s[%d].limitKopecks must be a non-negative integer.', $field, $index));
            }
            if (isset($seen[$year])) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s: duplicate year %d.', $field, $year));
            }
            $seen[$year] = true;
            $result[] = ['year' => $year, 'limitKopecks' => $limit];
        }

        usort($result, static fn (array $a, array $b): int => $a['year'] <=> $b['year']);

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function parseStringList(mixed $raw, string $field, int $maxLength): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a list.', $field));
        }

        $result = [];
        foreach ($raw as $item) {
            if (!is_string($item) || trim($item) === '' || mb_strlen(trim($item)) > $maxLength) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s items must be non-empty strings up to %d characters.', $field, $maxLength));
            }
            $result[] = trim($item);
        }

        return array_values(array_unique($result));
    }

    /**
     * @return list<int>
     */
    private static function parseIntList(mixed $raw, string $field): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a list.', $field));
        }

        $result = [];
        foreach ($raw as $item) {
            if (!is_int($item) || $item < 1) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s items must be positive integers.', $field));
            }
            $result[] = $item;
        }

        return array_values(array_unique($result));
    }

    /**
     * @return list<array{from: string, to: string}>
     */
    private static function parseDateRanges(mixed $raw, string $field): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a list.', $field));
        }

        $result = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s[%d] must be an object.', $field, $index));
            }
            $from = $item['from'] ?? null;
            $to = $item['to'] ?? null;
            if (!is_string($from) || !is_string($to) || !self::isDate($from) || !self::isDate($to) || $from > $to) {
                throw new PayrollPolicyInvalidException(sprintf('config.%s[%d] requires Y-m-d from <= to.', $field, $index));
            }
            $result[] = ['from' => $from, 'to' => $to];
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private static function parseNdflIncomeCodes(mixed $raw): array
    {
        $defaults = [
            'salary' => '2000',
            'vacation' => '2012',
            'vacation_compensation' => '2012',
            'severance' => '2000',
            'benefit_maternity' => '2300',
            'benefit_childcare' => '2300',
            'benefit_other' => '2300',
        ];
        if ($raw === null) {
            return $defaults;
        }
        if (!is_array($raw)) {
            throw new PayrollPolicyInvalidException('config.ndflIncomeCodes must be an object.');
        }

        $result = $defaults;
        foreach ($raw as $key => $code) {
            if (!is_string($key) || trim($key) === '') {
                throw new PayrollPolicyInvalidException('config.ndflIncomeCodes keys must be non-empty strings.');
            }
            if (!is_string($code) || trim($code) === '' || mb_strlen(trim($code)) > 16) {
                throw new PayrollPolicyInvalidException(sprintf('config.ndflIncomeCodes.%s must be a non-empty string up to 16 characters.', $key));
            }
            $result[trim($key)] = trim($code);
        }

        return $result;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalBool(array $data, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }
        if (!is_bool($data[$key])) {
            throw new PayrollPolicyInvalidException(sprintf('config.%s must be a boolean.', $key));
        }

        return $data[$key];
    }

    /**
     * @return list<array{maxExperienceMonths: int|null, rateBps: int}>
     */
    private static function parseSickLeaveExperienceRules(mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException('config.sickLeaveExperienceRules must be a non-empty list.');
        }

        $result = [];
        $previous = -1;
        $hasUnlimited = false;
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveExperienceRules[%d] must be an object.', $index));
            }
            if ($hasUnlimited) {
                throw new PayrollPolicyInvalidException('config.sickLeaveExperienceRules: unlimited rule must be the last one.');
            }
            if (!array_key_exists('maxExperienceMonths', $item)) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveExperienceRules[%d].maxExperienceMonths is required.', $index));
            }
            $max = $item['maxExperienceMonths'];
            if ($max === null) {
                $hasUnlimited = true;
            } elseif (!is_int($max) || $max <= $previous) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveExperienceRules[%d].maxExperienceMonths must be an increasing non-negative integer or null.', $index));
            } else {
                $previous = $max;
            }
            $rate = $item['rateBps'] ?? null;
            if (!is_int($rate) || $rate < 0 || $rate > 10000) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveExperienceRules[%d].rateBps must be between 0 and 10000.', $index));
            }
            $result[] = ['maxExperienceMonths' => $max, 'rateBps' => $rate];
        }

        if (!$hasUnlimited) {
            throw new PayrollPolicyInvalidException('config.sickLeaveExperienceRules must end with maxExperienceMonths: null.');
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    private static function parseSickLeaveCauseRates(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new PayrollPolicyInvalidException('config.sickLeaveCauseRatesBps must be an object.');
        }

        $result = [];
        foreach ($raw as $cause => $rate) {
            if (!is_string($cause) || SickLeaveCause::tryFrom($cause) === null) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveCauseRatesBps has unknown cause "%s".', (string) $cause));
            }
            if (!is_int($rate) || $rate < 0 || $rate > 10000) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveCauseRatesBps.%s must be between 0 and 10000.', $cause));
            }
            $result[$cause] = $rate;
        }

        return $result;
    }
}
