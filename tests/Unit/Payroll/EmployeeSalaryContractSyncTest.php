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
use App\Module\Employee\Application\Service\EmploymentContractPayrollProvider;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Enum\EmploymentContractStatus;
use App\Module\Employee\Domain\Enum\EmploymentContractType;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Payroll\Application\Service\EmployeeService;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryChangeRecalculatorInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class EmployeeSalaryContractSyncTest extends Unit
{
    public function testSalaryChangeSyncsActiveMainContract(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->once())
            ->method('syncActiveMainSalary')
            ->with(10, 3500000);

        $updated = $this->service($employees, $provider)->update(10, ['salary' => 3500000]);

        self::assertSame(3500000, $updated->getSalary());
    }

    public function testNonSalaryUpdateDoesNotTouchContracts(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->never())->method('syncActiveMainSalary');

        $this->service($employees, $provider)->update(10, ['position' => 'Ведущий специалист']);
    }

    public function testProviderUpdatesOnlyActiveMainContract(): void
    {
        $contract = $this->contract(EmploymentContractType::MAIN, 6000000);
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->method('findActiveMain')->with(10)->willReturn($contract);
        $contracts->expects($this->once())->method('save')->with($contract);

        $provider = new EmploymentContractPayrollProvider($contracts);
        $provider->syncActiveMainSalary(10, 3500000);

        self::assertSame(3500000, $contract->getSalaryKopecks());
        self::assertSame(EmploymentContractStatus::ACTIVE, $contract->getStatus());
    }

    public function testProviderDoesNothingWithoutActiveMainContract(): void
    {
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->method('findActiveMain')->with(10)->willReturn(null);
        $contracts->expects($this->never())->method('save');

        $provider = new EmploymentContractPayrollProvider($contracts);
        $provider->syncActiveMainSalary(10, 3500000);
    }

    public function testProviderSkipsSaveWhenSalaryAlreadyMatches(): void
    {
        $contract = $this->contract(EmploymentContractType::MAIN, 3500000);
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->method('findActiveMain')->with(10)->willReturn($contract);
        $contracts->expects($this->never())->method('save');

        $provider = new EmploymentContractPayrollProvider($contracts);
        $provider->syncActiveMainSalary(10, 3500000);
    }

    public function testSalaryChangeRecalculatesCalculatedPayments(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->once())->method('syncActiveMainSalary')->with(10, 3500000);

        $recalculator = $this->createMock(PayrollSalaryChangeRecalculatorInterface::class);
        $recalculator
            ->expects($this->once())
            ->method('recalculateCalculatedForEmployee')
            ->with(10)
            ->willReturn(1);

        $updated = $this->service($employees, $provider, $recalculator)->update(10, ['salary' => 3500000]);
        self::assertSame(3500000, $updated->getSalary());
    }

    public function testNonSalaryUpdateDoesNotRecalculatePayments(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->never())->method('syncActiveMainSalary');

        $recalculator = $this->createMock(PayrollSalaryChangeRecalculatorInterface::class);
        $recalculator->expects($this->never())->method('recalculateCalculatedForEmployee');

        $this->service($employees, $provider, $recalculator)->update(10, ['position' => 'Ведущий специалист']);
    }

    public function testNdflPayerChangeRecalculatesCalculatedPayments(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->never())->method('syncActiveMainSalary');

        $recalculator = $this->createMock(PayrollSalaryChangeRecalculatorInterface::class);
        $recalculator
            ->expects($this->once())
            ->method('recalculateCalculatedForEmployee')
            ->with(10, 'ndfl_payer_changed')
            ->willReturn(1);

        $updated = $this->service($employees, $provider, $recalculator)
            ->update(10, ['ndflPayer' => 'employee']);

        self::assertSame('employee', $updated->getNdflPayer());
    }

    public function testSalaryAndNdflPayerChangeRecalculatesOnceWithSalaryReason(): void
    {
        $employee = $this->employee(10, 6000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(10)->willReturn($employee);
        $employees->expects($this->once())->method('save')->with($employee);

        $provider = $this->createMock(PayrollContractProviderInterface::class);
        $provider->expects($this->once())->method('syncActiveMainSalary')->with(10, 3500000);

        $recalculator = $this->createMock(PayrollSalaryChangeRecalculatorInterface::class);
        $recalculator
            ->expects($this->once())
            ->method('recalculateCalculatedForEmployee')
            ->with(10)
            ->willReturn(1);

        $this->service($employees, $provider, $recalculator)
            ->update(10, ['salary' => 3500000, 'ndflPayer' => 'employee']);
    }

    private function service(
        EmployeeRepositoryInterface $employees,
        PayrollContractProviderInterface $provider,
        ?PayrollSalaryChangeRecalculatorInterface $recalculator = null,
    ): EmployeeService {
        return new EmployeeService(
            $employees,
            $this->createMock(PayrollPaymentRepositoryInterface::class),
            $this->createMock(SettingsServiceInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(LegalEntityRepositoryInterface::class),
            $this->createMock(UserRepositoryInterface::class),
            contractProvider: $provider,
            salaryRecalculator: $recalculator,
        );
    }

    private function employee(int $id, int $salary): Employee
    {
        $employee = new Employee(
            fullName: 'Иванов Иван Иванович',
            position: 'Специалист',
            hireDate: new DateTimeImmutable('2025-01-01'),
            salary: $salary,
        );

        (new ReflectionProperty(Employee::class, 'id'))->setValue($employee, $id);

        return $employee;
    }

    private function contract(EmploymentContractType $type, int $salary): EmploymentContract
    {
        return new EmploymentContract(
            employeeId: 10,
            number: 'ТД-001',
            type: $type,
            startDate: new DateTimeImmutable('2025-01-01'),
            position: 'Специалист',
            salaryKopecks: $salary,
            status: EmploymentContractStatus::ACTIVE,
        );
    }
}
