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

use InvalidArgumentException;

/**
 * Итог расчёта больничного: доли работодателя/СФР, НДФЛ по частям, взносы
 * только на долю работодателя. Все суммы — целые копейки.
 *
 * @psalm-immutable
 */
final readonly class SickLeaveCalculationResult
{
    /**
     * @param array<string, mixed> $breakdown
     * @param list<string> $warnings
     */
    public function __construct(
        public int $employerAmount,
        public int $sfrAmount,
        public int $ndfl,
        public int $ndflEmployer,
        public int $ndflSfr,
        public int $contributions,
        public int $netAmount,
        public int $netSfrAmount,
        public string $currency,
        public ?int $policyId,
        public array $breakdown,
        public array $warnings = [],
    ) {
        if (
            $employerAmount < 0 || $sfrAmount < 0 || $ndfl < 0 || $ndflEmployer < 0 || $ndflSfr < 0
            || $contributions < 0 || $netAmount < 0 || $netSfrAmount < 0
        ) {
            throw new InvalidArgumentException('Sick leave amounts must not be negative.');
        }
        if ($ndfl !== $ndflEmployer + $ndflSfr) {
            throw new InvalidArgumentException('Total sick leave NDFL must equal the sum of its parts.');
        }
        if ($netAmount !== $employerAmount - $ndflEmployer) {
            throw new InvalidArgumentException('Employer net amount must equal employer amount minus employer NDFL.');
        }
        if ($netSfrAmount !== $sfrAmount - $ndflSfr) {
            throw new InvalidArgumentException('SFR net amount must equal SFR amount minus SFR NDFL.');
        }
    }

    public function grossAmount(): int
    {
        return $this->employerAmount + $this->sfrAmount;
    }

    public function totalNetAmount(): int
    {
        return $this->netAmount + $this->netSfrAmount;
    }
}
