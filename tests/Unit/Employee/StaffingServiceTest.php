<?php

declare(strict_types=1);

namespace App\Tests\Unit\Employee;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Employee\Application\Service\StaffingService;
use App\Module\Employee\Domain\Entity\StaffPosition;
use App\Module\Employee\Domain\Entity\StaffUnit;
use App\Module\Employee\Domain\Exception\StaffUnitConflictException;
use App\Module\Employee\Domain\Repository\StaffPositionRepositoryInterface;
use App\Module\Employee\Domain\Repository\StaffUnitRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class StaffingServiceTest extends Unit
{
    public function testCoverageAggregatesOccupiedAndVacantRates(): void
    {
        $position = $this->position();
        $occupied = new StaffUnit(1, '1.00', 12000000, new DateTimeImmutable('2026-01-01'), 7);
        $vacant = new StaffUnit(1, '0.50', 6000000, new DateTimeImmutable('2026-01-01'));

        $positions = $this->createMock(StaffPositionRepositoryInterface::class);
        $positions->method('findAll')->willReturn([$position]);
        $positions->method('findById')->with(1)->willReturn($position);
        $units = $this->createMock(StaffUnitRepositoryInterface::class);
        $units->method('findAll')->willReturn([$occupied, $vacant]);

        $service = new StaffingService($positions, $units, $this->createMock(EmployeeRepositoryInterface::class), null, $this->createMock(AuditServiceInterface::class));
        $coverage = $service->coverage();

        $this->assertCount(1, $coverage['positions']);
        $this->assertSame(1, $coverage['totals']['occupied']);
        $this->assertSame(1, $coverage['totals']['vacant']);
        $this->assertSame('1.00', $coverage['totals']['occupiedRate']);
        $this->assertSame('0.50', $coverage['totals']['vacantRate']);
    }

    public function testSecondActiveUnitForEmployeeIsRejected(): void
    {
        $position = $this->position();
        $positions = $this->createMock(StaffPositionRepositoryInterface::class);
        $positions->method('findById')->with(1)->willReturn($position);
        $employees = $this->createMock(EmployeeRepositoryInterface::class);
        $employees->method('findById')->with(7)->willReturn(new Employee('Иванов Иван', 'Специалист', new DateTimeImmutable('2026-01-01'), 10000000));
        $existing = new StaffUnit(1, '1.00', 10000000, new DateTimeImmutable('2026-01-01'), 7);
        $units = $this->createMock(StaffUnitRepositoryInterface::class);
        $units->method('findActiveByEmployee')->with(7, null)->willReturn($existing);
        $units->expects($this->never())->method('save');

        $service = new StaffingService($positions, $units, $employees, null, $this->createMock(AuditServiceInterface::class));

        $this->expectException(StaffUnitConflictException::class);
        $service->createUnit(['positionId' => 1, 'employeeId' => 7, 'startDate' => '2026-02-01']);
    }

    private function position(): StaffPosition
    {
        $position = new StaffPosition('Инженер', 'ENG', null, 10000000, 15000000, '1.00', 'active', 0);
        (new ReflectionProperty($position, 'id'))->setValue($position, 1);

        return $position;
    }
}
