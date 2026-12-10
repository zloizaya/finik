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
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Payroll\Application\Service\EmployeeService;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;
use ReflectionProperty;

final class EmployeeProfileTest extends Unit
{
    public function testUpdateAppliesPersonalAndEmploymentFields(): void
    {
        $employee = $this->employee(10);
        $manager = $this->employee(20, 'Петров Пётр Петрович');

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees
            ->method('findById')
            ->willReturnCallback(static fn (int $id): ?Employee => match ($id) {
                10 => $employee,
                20 => $manager,
                default => null,
            });
        $employees->expects($this->once())->method('save')->with($employee);

        $service = $this->service($employees);

        $updated = $service->update(10, [
            'phone' => '+79991234567',
            'email' => 'ivanov@example.com',
            'birthDate' => '1990-05-01',
            'managerId' => 20,
            'employmentType' => 'full-time',
            'schedule' => '5/2',
            'probationEndDate' => '2026-01-31',
            'address' => 'Москва, ул. Тверская, 1',
        ]);

        self::assertSame('+79991234567', $updated->getPhone());
        self::assertSame('ivanov@example.com', $updated->getEmail());
        self::assertSame('1990-05-01', $updated->getBirthDate()?->format('Y-m-d'));
        self::assertSame(20, $updated->getManagerId());
        self::assertSame('full-time', $updated->getEmploymentType());
        self::assertSame('5/2', $updated->getSchedule());
        self::assertSame('2026-01-31', $updated->getProbationEndDate()?->format('Y-m-d'));
        self::assertSame('Москва, ул. Тверская, 1', $updated->getAddress());
    }

    public function testCreateAppliesOptionalProfile(): void
    {
        $manager = $this->employee(20, 'Петров Пётр Петрович');

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(20)->willReturn($manager);
        $employees->expects($this->once())->method('save');

        $service = $this->service($employees);

        $employee = $service->create(
            'Иванов Иван Иванович',
            'Менеджер',
            new DateTimeImmutable('2025-01-01'),
            1000000,
            'RUB',
            10,
            profile: [
                'phone' => '+79991234567',
                'managerId' => 20,
                'employmentType' => 'full-time',
            ],
        );

        self::assertSame('+79991234567', $employee->getPhone());
        self::assertSame(20, $employee->getManagerId());
        self::assertSame('full-time', $employee->getEmploymentType());
    }

    public function testManagerCannotBeSelf(): void
    {
        $employee = $this->employee(10);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->never())->method('save');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Employee cannot be their own manager.');

        $this->service($employees)->update(10, ['managerId' => 10]);
    }

    public function testManagerMustExist(): void
    {
        $employee = $this->employee(10);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees
            ->method('findById')
            ->willReturnCallback(static fn (int $id): ?Employee => $id === 10 ? $employee : null);
        $employees->expects($this->never())->method('save');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Manager not found.');

        $this->service($employees)->update(10, ['managerId' => 99]);
    }

    public function testInvalidPhoneIsRejected(): void
    {
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($this->employee(10));
        $employees->expects($this->never())->method('save');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Phone must match +7XXXXXXXXXX.');

        $this->service($employees)->update(10, ['phone' => '8 999 123-45-67']);
    }

    public function testInvalidEmailIsRejected(): void
    {
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($this->employee(10));
        $employees->expects($this->never())->method('save');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Email is invalid.');

        $this->service($employees)->update(10, ['email' => 'not-an-email']);
    }

    public function testFutureBirthDateIsRejected(): void
    {
        $employee = $this->employee(10);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->never())->method('save');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Birth date must be in the past.');

        $this->service($employees)->update(10, [
            'birthDate' => (new DateTimeImmutable('today'))->modify('+1 day')->format('Y-m-d'),
        ]);
    }

    public function testClearingOptionalFields(): void
    {
        $employee = $this->employee(10);
        $employee->changePhone('+79991234567');
        $employee->changeEmail('ivanov@example.com');
        $employee->changeManagerId(20);

        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $updated = $this->service($employees)->update(10, [
            'phone' => '',
            'email' => null,
            'managerId' => null,
        ]);

        self::assertNull($updated->getPhone());
        self::assertNull($updated->getEmail());
        self::assertNull($updated->getManagerId());
    }

    private function service(
        ?EmployeeRepositoryInterface $employees = null,
    ): EmployeeService {
        return new EmployeeService(
            $employees ?? $this->createMock(EmployeeRepositoryInterface::class),
            $this->createMock(PayrollPaymentRepositoryInterface::class),
            $this->createMock(SettingsServiceInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(LegalEntityRepositoryInterface::class),
            $this->createMock(UserRepositoryInterface::class),
        );
    }

    private function employee(int $id, string $fullName = 'Иванов Иван Иванович'): Employee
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
