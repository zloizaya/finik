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
 * Итог массового расчёта начислений за период.
 *
 * @psalm-immutable
 */
final readonly class PayrollRunResult
{
    /** Сумма начислений (gross) по всем созданным начислениям, копейки. */
    public int $gross;

    /** Сумма к выплате (net) по всем созданным начислениям, копейки. */
    public int $net;

    /**
     * @param list<PayrollPaymentSummary> $payments
     * @param list<string> $skipped описания сотрудников, которым начисление не производилось
     */
    public function __construct(
        public array $payments,
        public array $skipped,
        public int $employeesProcessed,
        public string $periodStart,
        public string $periodEnd,
    ) {
        if ($employeesProcessed < 0) {
            throw new InvalidArgumentException('Employees processed must not be negative.');
        }

        $gross = 0;
        $net = 0;

        foreach ($payments as $payment) {
            $gross += $payment->gross;
            $net += $payment->net;
        }

        $this->gross = $gross;
        $this->net = $net;
    }
}
