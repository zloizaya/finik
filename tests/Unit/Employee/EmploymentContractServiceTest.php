<?php

declare(strict_types=1);

namespace App\Tests\Unit\Employee;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Employee\Application\Service\EmploymentContractService;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Exception\EmploymentContractConflictException;
use App\Module\Employee\Domain\Repository\EmploymentContractAmendmentRepositoryInterface;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Employee\Domain\Repository\HrOrderRepositoryInterface;
use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class EmploymentContractServiceTest extends Unit
{
    public function testSecondActiveMainContractIsRejected(): void
    {
        $employee = new Employee('Иванов Иван', 'Специалист', new DateTimeImmutable('2026-01-01'), 10000000);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(1)->willReturn($employee);

        $active = new EmploymentContract(1, 'ТД-1', 'main', new DateTimeImmutable('2026-01-01'), 'Специалист', 10000000, status: 'active');
        $contracts = $this->createMock(EmploymentContractRepositoryInterface::class);
        $contracts->method('findActiveMain')->with(1, null)->willReturn($active);
        $contracts->expects($this->never())->method('save');

        $service = new EmploymentContractService(
            $contracts,
            $this->createMock(EmploymentContractAmendmentRepositoryInterface::class),
            $employees,
            $this->createMock(HrOrderRepositoryInterface::class),
            $this->createMock(EmployeeHistoryServiceInterface::class),
            $this->createMock(AuditServiceInterface::class),
        );

        $this->expectException(EmploymentContractConflictException::class);

        $service->createContract(1, [
            'number' => 'ТД-2',
            'type' => 'main',
            'startDate' => '2026-02-01',
            'position' => 'Специалист',
            'salaryKopecks' => 12000000,
            'status' => 'active',
        ]);
    }
}
