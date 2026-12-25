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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use DateTimeImmutable;

/**
 * Опциональный read-only провайдер отсутствий (адаптер в модуле Absence).
 *
 * Модуль Payroll не зависит от инфраструктуры/сущностей Absence: если модуль
 * отсутствий отключён или адаптер не зарегистрирован, отсутствия не учитываются.
 */
interface PayrollAbsenceProviderInterface
{
    /**
     * Отсутствия сотрудника, пересекающие период [from, to] включительно.
     *
     * @return list<PayrollAbsenceInterval>
     */
    public function absencesForEmployee(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;
}
