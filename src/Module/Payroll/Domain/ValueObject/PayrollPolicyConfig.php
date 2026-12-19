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

use App\Module\Payroll\Domain\Exception\PayrollPolicyInvalidException;

use function array_is_list;
use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;
use function trim;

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

        return new self(
            $brackets,
            $limit,
            $tariffs,
            $mrot,
            $coefficient,
            $nonResident,
            $sickDays,
            $sickLimit,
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
        ];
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
}
