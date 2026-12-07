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

namespace App\Module\Payroll\Domain\Exception;

use App\Module\Payroll\Domain\Entity\Employee;

final class EmployeeTerminatedException extends \RuntimeException
{
    public const CODE = 'EMPLOYEE_TERMINATED';

    public static function forEmployee(Employee $employee): self
    {
        return new self(
            sprintf('Terminated employee "%s" cannot be assigned to a user.', $employee->getFullName()),
        );
    }

    /**
     * @return array{code: string}
     */
    public function toErrorData(): array
    {
        return ['code' => self::CODE];
    }
}
