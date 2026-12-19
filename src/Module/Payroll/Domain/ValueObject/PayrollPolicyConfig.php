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
        ];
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
    private static function parseSickLeaveBaseLimits(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new PayrollPolicyInvalidException('config.sickLeaveBaseLimits must be a list.');
        }

        $result = [];
        $seen = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveBaseLimits[%d] must be an object.', $index));
            }
            $year = $item['year'] ?? null;
            $limit = $item['limitKopecks'] ?? null;
            if (!is_int($year) || $year < 2000 || $year > 2200) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveBaseLimits[%d].year must be between 2000 and 2200.', $index));
            }
            if (!is_int($limit) || $limit < 0) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveBaseLimits[%d].limitKopecks must be a non-negative integer.', $index));
            }
            if (isset($seen[$year])) {
                throw new PayrollPolicyInvalidException(sprintf('config.sickLeaveBaseLimits: duplicate year %d.', $year));
            }
            $seen[$year] = true;
            $result[] = ['year' => $year, 'limitKopecks' => $limit];
        }

        usort($result, static fn (array $a, array $b): int => $a['year'] <=> $b['year']);

        return $result;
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
