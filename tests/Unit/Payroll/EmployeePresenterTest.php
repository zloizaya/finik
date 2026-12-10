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

namespace App\Tests\Unit\Payroll;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Payroll\Api\Presenter\EmployeePresenter;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class EmployeePresenterTest extends Unit
{
    public function testPresentsProfileFieldsManagerAndDepartment(): void
    {
        $employee = $this->employee(10, 'Иванов Иван Иванович');
        $employee->changePhone('+79991234567');
        $employee->changeEmail('ivanov@example.com');
        $employee->changeBirthDate(new DateTimeImmutable('1990-05-01'));
        $employee->changeManagerId(20);
        $employee->changeEmploymentType('full-time');
        $employee->changeSchedule('5/2');
        $employee->changeProbationEndDate(new DateTimeImmutable('2026-01-31'));
        $employee->changeAddress('Москва, ул. Тверская, 1');
        $employee->changeDepartment(3);
        $employee->changeUser(5);

        $manager = $this->employee(20, 'Петров Пётр Петрович');
        $department = new Department('Продажи');
        $user = new User('petrov@example.com', 'hash');
        $user->changeProfile('Пётр', 'Петров', 'Петрович', null);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(20)->willReturn($manager);

        $departments = $this->createMock(DepartmentRepositoryInterface::class);
        $departments->method('findById')->with(3)->willReturn($department);

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(5)->willReturn($user);

        $presented = (new EmployeePresenter(
            departmentRepository: $departments,
            userRepository: $users,
            employeeRepository: $employees,
        ))->present($employee);

        self::assertSame('+79991234567', $presented['phone']);
        self::assertSame('ivanov@example.com', $presented['email']);
        self::assertSame('1990-05-01', $presented['birthDate']);
        self::assertSame(20, $presented['managerId']);
        self::assertSame('Петров Пётр Петрович', $presented['managerName']);
        self::assertSame('full-time', $presented['employmentType']);
        self::assertSame('5/2', $presented['schedule']);
        self::assertSame('2026-01-31', $presented['probationEndDate']);
        self::assertSame('Москва, ул. Тверская, 1', $presented['address']);
        self::assertSame('Продажи', $presented['departmentName']);
        self::assertSame('Петров Пётр Петрович', $presented['userName']);
        self::assertSame('petrov@example.com', $presented['userEmail']);
    }

    private function employee(int $id, string $fullName): Employee
    {
        $employee = new Employee(
            fullName: $fullName,
            position: 'Специалист',
            hireDate: new DateTimeImmutable('2025-01-01'),
            salary: 1000000,
        );

        (new ReflectionProperty(Employee::class, 'id'))->setValue($employee, $id);

        return $employee;
    }
}
