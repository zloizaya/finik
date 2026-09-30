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

/**
 * Строка итога расчёта начислений.
 *
 * @psalm-immutable
 */
final readonly class PayrollPaymentSummary
{
    public function __construct(
        public int $paymentId,
        public int $employeeId,
        public string $employeeName,
        public string $currency,
        public int $gross,
        public int $ndfl,
        public int $contributions,
        public int $net,
        public int $months,
    ) {
    }

    public function toArray(): array
    {
        return [
            'paymentId' => $this->paymentId,
            'employeeId' => $this->employeeId,
            'employeeName' => $this->employeeName,
            'currency' => $this->currency,
            'gross' => $this->gross,
            'ndfl' => $this->ndfl,
            'contributions' => $this->contributions,
            'net' => $this->net,
            'months' => $this->months,
        ];
    }
}
