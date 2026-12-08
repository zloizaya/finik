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

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Payroll\Application\Service\EmployeeService;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Enum\EmployeeStatus;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\EmployeeTerminatedException;
use App\Module\Payroll\Domain\Exception\EmployeeUserAlreadyMappedException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use Codeception\Test\Unit;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use PDOException;
use ReflectionProperty;

final class EmployeeUserMappingTest extends Unit
{
    public function testAssignsAndUnassignsUserWithAudit(): void
    {
        $employee = $this->employee(10);
        $user = $this->user(5);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->method('findByUserId')->with(5)->willReturn(null);
        $employees->expects($this->exactly(2))->method('save')->with($employee);

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(5)->willReturn($user);

        $audit = $this->createMock(AuditServiceInterface::class);
        $audit->expects($this->exactly(2))->method('log');

        $service = $this->service($employees, $users, $audit);

        self::assertSame(5, $service->assignUser(10, 5)->getUserId());

        self::assertNull($service->assignUser(10, null)->getUserId());
    }

    public function testEmployeeNotFound(): void
    {
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(404)->willReturn(null);

        $this->expectException(EmployeeNotFoundException::class);

        $this->service($employees)->assignUser(404, 1);
    }

    public function testUserNotFound(): void
    {
        $employee = $this->employee(10);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->never())->method('save');

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(404)->willReturn(null);

        $this->expectException(UserNotFoundException::class);

        $this->service($employees, $users)->assignUser(10, 404);
    }

    public function testTerminatedEmployeeCannotBeAssigned(): void
    {
        $employee = $this->employee(10, EmployeeStatus::TERMINATED);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->never())->method('save');

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(5)->willReturn($this->user(5));

        try {
            $this->service($employees, $users)->assignUser(10, 5);
            self::fail('Terminated employee must not be assigned to a user.');
        } catch (EmployeeTerminatedException $exception) {
            self::assertSame(
                ['code' => 'EMPLOYEE_TERMINATED'],
                $exception->toErrorData(),
            );
        }
    }

    public function testTerminatedEmployeeCanBeUnassigned(): void
    {
        $employee = $this->employee(10, EmployeeStatus::TERMINATED);
        $employee->changeUser(5);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $service = $this->service($employees);

        self::assertNull($service->assignUser(10, null)->getUserId());
    }

    public function testUserMappedToAnotherEmployeeIsRejected(): void
    {
        $employee = $this->employee(10);
        $conflict = $this->employee(20, fullName: 'Петров Пётр Петрович');

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->method('findByUserId')->with(5)->willReturn($conflict);
        $employees->expects($this->never())->method('save');

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(5)->willReturn($this->user(5));

        try {
            $this->service($employees, $users)->assignUser(10, 5);
            self::fail('User must not be mapped to a second employee.');
        } catch (EmployeeUserAlreadyMappedException $exception) {
            self::assertSame(20, $exception->getConflictEmployee()->getId());
            self::assertSame(
                [
                    'code' => 'EMPLOYEE_USER_ALREADY_MAPPED',
                    'employee' => ['id' => 20, 'fullName' => 'Петров Пётр Петрович'],
                ],
                $exception->toErrorData(),
            );
        }
    }

    public function testUniqueIndexViolationIsMappedToDuplicateConflict(): void
    {
        $employee = $this->employee(10);
        $conflict = $this->employee(20, fullName: 'Петров Пётр Петрович');

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees
            ->expects($this->exactly(2))
            ->method('findByUserId')
            ->with(5)
            ->willReturnOnConsecutiveCalls(null, $conflict);
        $employees
            ->expects($this->once())
            ->method('save')
            ->willThrowException(new ConstrainException(
                new PDOException(
                    'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "employees_user_id_unique"',
                ),
                'UPDATE employees SET user_id = 5 WHERE id = 10',
            ));

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->with(5)->willReturn($this->user(5));

        try {
            $this->service($employees, $users)->assignUser(10, 5);
            self::fail('Unique index violation must be reported as a mapping conflict.');
        } catch (EmployeeUserAlreadyMappedException $exception) {
            self::assertSame(20, $exception->getConflictEmployee()->getId());
        }
    }

    private function service(
        ?EmployeeRepositoryInterface $employees = null,
        ?UserRepositoryInterface $users = null,
        ?AuditServiceInterface $audit = null,
    ): EmployeeService {
        return new EmployeeService(
            $employees ?? $this->createMock(EmployeeRepositoryInterface::class),
            $this->createMock(PayrollPaymentRepositoryInterface::class),
            $this->createMock(SettingsServiceInterface::class),
            $audit ?? $this->createMock(AuditServiceInterface::class),
            $this->createMock(LegalEntityRepositoryInterface::class),
            $users ?? $this->createMock(UserRepositoryInterface::class),
        );
    }

    private function employee(
        int $id,
        EmployeeStatus $status = EmployeeStatus::ACTIVE,
        string $fullName = 'Иванов Иван Иванович',
    ): Employee {
        $employee = new Employee(
            fullName: $fullName,
            position: 'Специалист',
            hireDate: new DateTimeImmutable('2025-01-01'),
            salary: 1000000,
            status: $status,
        );

        (new ReflectionProperty(Employee::class, 'id'))->setValue($employee, $id);

        return $employee;
    }

    private function user(int $id): User
    {
        $user = new User('user' . $id . '@example.com', 'hash');

        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
