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

namespace App\Module\Absence\Application\Service;

use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollAbsenceProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollAbsenceInterval;
use DateTimeImmutable;

/**
 * Read-only адаптер отсутствий для расчёта ФОТ.
 */
final readonly class AbsencePayrollProvider implements PayrollAbsenceProviderInterface
{
    public function __construct(
        private AbsenceRepositoryInterface $absences,
        private AbsenceTypeRepositoryInterface $types,
    ) {
    }

    public function absencesForEmployee(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $typesById = [];
        foreach ($this->types->findAll() as $type) {
            $id = $type->getId();
            if ($id !== null) {
                $typesById[$id] = $type;
            }
        }

        $result = [];
        $absences = $this->absences->findAll([
            'from' => $from,
            'to' => $to,
            'employeeId' => $employeeId,
        ]);
        foreach ($absences as $absence) {
            $type = $typesById[$absence->getTypeId()] ?? null;
            $result[] = new PayrollAbsenceInterval(
                $absence->getStartDate(),
                $absence->getEndDate(),
                $type?->getCode() ?? 'other',
                $type?->getName() ?? 'Отсутствие',
                $absence->getId(),
            );
        }

        return $result;
    }
}
