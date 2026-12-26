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

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;

use function implode;
use function trim;

/**
 * @implements PresenterInterface<Employee>
 */
final readonly class EmployeePresenter implements PresenterInterface
{
    public function __construct(
        private ?DepartmentRepositoryInterface $departmentRepository = null,
        private ?UserRepositoryInterface $userRepository = null,
        private ?EmployeeRepositoryInterface $employeeRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Employee) {
            return [];
        }

        $userId = $value->getUserId();
        $user = $userId === null ? null : $this->userRepository?->findById($userId);
        $managerId = $value->getManagerId();

        return [
            'id' => $value->getId(),
            'fullName' => $value->getFullName(),
            'position' => $value->getPosition(),
            'phone' => $value->getPhone(),
            'email' => $value->getEmail(),
            'birthDate' => $value->getBirthDate()?->format('Y-m-d'),
            'managerId' => $managerId,
            'managerName' => $managerId === null
                ? null
                : $this->employeeRepository?->findById($managerId)?->getFullName(),
            'employmentType' => $value->getEmploymentType(),
            'schedule' => $value->getSchedule(),
            'probationEndDate' => $value->getProbationEndDate()?->format('Y-m-d'),
            'address' => $value->getAddress(),
            'hireDate' => $value->getHireDate()->format('Y-m-d'),
            'terminationDate' => $value->getTerminationDate()?->format('Y-m-d'),
            'salary' => $value->getSalary(),
            'currency' => $value->getCurrency(),
            'paymentDay' => $value->getPaymentDay(),
            'ndflPayer' => $value->getNdflPayer(),
            'payoutFrequency' => $value->getPayoutFrequency(),
            'paymentDay2' => $value->getPaymentDay2(),
            'paymentWeekday' => $value->getPaymentWeekday(),
            'legalEntityId' => $value->getLegalEntityId(),
            'departmentId' => $value->getDepartmentId(),
            'departmentName' => ($departmentId = $value->getDepartmentId()) === null ? null : $this->departmentRepository?->findById($departmentId)?->getName(),
            'userId' => $userId,
            'userName' => $user === null ? null : $this->userDisplayName($user),
            'userEmail' => $user?->getEmail(),
            'status' => $value->getStatus(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    private function userDisplayName(User $user): string
    {
        $parts = [];
        foreach ([$user->getLastName(), $user->getFirstName(), $user->getMiddleName()] as $part) {
            if ($part !== null && trim($part) !== '') {
                $parts[] = trim($part);
            }
        }

        return $parts === [] ? $user->getEmail() : implode(' ', $parts);
    }
}
