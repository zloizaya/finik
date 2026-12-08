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

final class EmployeeUserAlreadyMappedException extends \RuntimeException
{
    public const CODE = 'EMPLOYEE_USER_ALREADY_MAPPED';

    private function __construct(
        string $message,
        private readonly Employee $conflictEmployee,
    ) {
        parent::__construct($message);
    }

    public static function forEmployee(Employee $conflictEmployee): self
    {
        return new self(
            sprintf(
                'User is already mapped to employee "%s" (#%d).',
                $conflictEmployee->getFullName(),
                (int) $conflictEmployee->getId(),
            ),
            $conflictEmployee,
        );
    }

    public function getConflictEmployee(): Employee
    {
        return $this->conflictEmployee;
    }

    /**
     * @return array{code: string, employee: array{id: int|null, fullName: string}}
     */
    public function toErrorData(): array
    {
        return [
            'code' => self::CODE,
            'employee' => [
                'id' => $this->conflictEmployee->getId(),
                'fullName' => $this->conflictEmployee->getFullName(),
            ],
        ];
    }
}
