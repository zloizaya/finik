<?php

declare(strict_types=1);

namespace App\Tests\Unit\Absence;

use App\Module\Absence\Application\Service\AbsenceService;
use App\Module\Absence\Application\Service\AbsenceTypeService;
use App\Module\Absence\Domain\Entity\Absence;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Exception\AbsenceOverlapException;
use App\Module\Absence\Domain\Exception\AbsenceTypeInUseException;
use App\Module\Absence\Domain\Repository\AbsenceRepositoryInterface;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Enum\EmployeeStatus;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Tests\Unit\Auth\Stub\NoopAuditService;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;
use ReflectionProperty;

use function array_column;
use function array_filter;
use function array_keys;
use function array_slice;
use function array_values;
use function count;

final class AbsenceServiceTest extends Unit
{
    public function testOverlapOnSameDayIsRejected(): void
    {
        $service = $this->service();
        $service->create($this->payload(1, 1, '2026-01-10', '2026-01-10'));

        $this->expectException(AbsenceOverlapException::class);

        $service->create($this->payload(1, 1, '2026-01-10', '2026-01-10'));
    }

    public function testAdjacentRangesDoNotOverlap(): void
    {
        $service = $this->service();
        $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));

        $after = $service->create($this->payload(1, 1, '2026-01-13', '2026-01-15'));
        $before = $service->create($this->payload(1, 2, '2026-01-09', '2026-01-09'));

        self::assertSame('2026-01-13', $after->getStartDate()->format('Y-m-d'));
        self::assertSame('2026-01-09', $before->getEndDate()->format('Y-m-d'));
    }

    public function testDifferentEmployeesMayShareTheSameDates(): void
    {
        $service = $this->service();
        $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));

        $other = $service->create($this->payload(2, 1, '2026-01-10', '2026-01-12'));

        self::assertSame(2, $other->getEmployeeId());
    }

    public function testUpdateDoesNotConflictWithItselfButConflictsWithAnotherAbsence(): void
    {
        $service = $this->service();
        $first = $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));

        $updated = $service->update((int) $first->getId(), [
            'startDate' => '2026-01-10',
            'endDate' => '2026-01-12',
            'comment' => 'Уточнение',
        ]);
        self::assertSame('Уточнение', $updated->getComment());

        $second = $service->create($this->payload(1, 1, '2026-01-20', '2026-01-22'));

        $this->expectException(AbsenceOverlapException::class);
        $service->update((int) $second->getId(), [
            'startDate' => '2026-01-12',
            'endDate' => '2026-01-21',
        ]);
    }

    public function testSoftDeletedAbsenceIsIgnoredByOverlapChecksAndLists(): void
    {
        $service = $this->service();
        $absence = $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));
        $service->delete((int) $absence->getId());

        self::assertSame([], $service->findAll());

        $replacement = $service->create($this->payload(1, 2, '2026-01-10', '2026-01-12'));
        self::assertSame(2, $replacement->getTypeId());
    }

    public function testCalendarIncludesInclusiveRangeAndLeapDay(): void
    {
        $service = $this->service();
        $absence = $service->create($this->payload(1, 1, '2024-02-28', '2024-03-01'));

        $calendar = $service->calendar('2024-02-01', '2024-03-31');

        self::assertSame(
            ['2024-02-28', '2024-02-29', '2024-03-01'],
            array_column($calendar['days'], 'date'),
        );
        self::assertSame((int) $absence->getId(), $calendar['days'][0]['absenceId']);
        self::assertSame(1, $calendar['days'][0]['employeeId']);
        self::assertTrue($calendar['days'][0]['isStart']);
        self::assertTrue($calendar['days'][2]['isEnd']);
        self::assertCount(2, $calendar['employees']);
        self::assertSame(
            [
                'employeeId' => 1,
                'fullName' => 'Иванов Иван Иванович',
                'position' => 'Бухгалтер',
                'status' => 'active',
            ],
            $calendar['employees'][0],
        );
    }

    public function testEmployeeWithoutSystemUserCanHaveAbsence(): void
    {
        $service = $this->service();

        // В фейковом справочнике у сотрудников нет employees.user_id вовсе:
        // отсутствие всё равно создаётся и резолвится по employeeId.
        $absence = $service->create($this->payload(2, 1, '2026-02-01', '2026-02-03'));

        self::assertSame(2, $absence->getEmployeeId());
        self::assertSame(
            ['employeeId' => 2, 'fullName' => 'Петров Пётр Петрович', 'position' => 'Менеджер', 'status' => 'active'],
            $service->employees()[1],
        );
    }

    public function testTerminatedEmployeeCanHaveHistoricalAbsence(): void
    {
        $employees = new FakeEmployeeRepository([
            $this->employee(1, 'Иванов Иван Иванович', EmployeeStatus::TERMINATED),
        ]);
        $service = $this->service(employees: $employees);

        $absence = $service->create($this->payload(1, 1, '2025-12-01', '2025-12-05'));

        self::assertSame(1, $absence->getEmployeeId());
        self::assertSame('terminated', $service->employees()[0]['status']);
    }

    public function testUnknownEmployeeIsRejected(): void
    {
        $service = $this->service();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Employee 404 not found.');

        $service->create($this->payload(404, 1, '2026-01-10', '2026-01-12'));
    }

    public function testChangingEmployeeRevalidatesIt(): void
    {
        $service = $this->service();
        $absence = $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));

        $updated = $service->update((int) $absence->getId(), ['employeeId' => 2]);
        self::assertSame(2, $updated->getEmployeeId());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Employee 404 not found.');
        $service->update((int) $absence->getId(), ['employeeId' => 404]);
    }

    public function testEmployeesDirectoryIsSortedByFullNameAndIncludesStatuses(): void
    {
        $employees = new FakeEmployeeRepository([
            $this->employee(2, 'Яковлев Яков Яковлевич', EmployeeStatus::ON_LEAVE),
            $this->employee(1, 'Абрамов Алексей Викторович'),
        ]);
        $service = $this->service(employees: $employees);

        $directory = $service->employees();

        self::assertSame([1, 2], array_column($directory, 'employeeId'));
        self::assertSame(['active', 'on_leave'], array_column($directory, 'status'));
        self::assertSame('Абрамов Алексей Викторович', $directory[0]['fullName']);
    }

    public function testInactiveTypeCannotBeUsedForNewAbsence(): void
    {
        $inactive = new AbsenceType('Архив', 'archived', '#999999', 30, false);
        $typeRepository = new FakeAbsenceTypeRepository([1 => $inactive]);
        $service = $this->service(new FakeAbsenceRepository(), $typeRepository);

        $this->expectException(InvalidArgumentException::class);
        $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));
    }

    public function testTypeInUseCountsSoftDeletedAbsences(): void
    {
        $absenceRepository = new FakeAbsenceRepository();
        $typeRepository = new FakeAbsenceTypeRepository([
            1 => new AbsenceType('Отпуск', 'vacation', '#4CAF50'),
            2 => new AbsenceType('Иное', 'other', '#9E9E9E'),
        ]);
        $service = $this->service($absenceRepository, $typeRepository);
        $typeService = new AbsenceTypeService($typeRepository, $absenceRepository, new NoopAuditService());

        $absence = $service->create($this->payload(1, 1, '2026-01-10', '2026-01-12'));
        $service->delete((int) $absence->getId());

        try {
            $typeService->delete(1);
            self::fail('Used type must not be deleted.');
        } catch (AbsenceTypeInUseException $exception) {
            self::assertSame(1, $exception->getUsageCount());
        }

        $typeService->delete(2);
        self::assertNull($typeRepository->findById(2));
    }

    private function service(
        ?FakeAbsenceRepository $absences = null,
        ?FakeAbsenceTypeRepository $types = null,
        ?FakeEmployeeRepository $employees = null,
    ): AbsenceService {
        return new AbsenceService(
            $absences ?? new FakeAbsenceRepository(),
            $types ?? new FakeAbsenceTypeRepository([
                1 => new AbsenceType('Отпуск', 'vacation', '#4CAF50'),
                2 => new AbsenceType('Иное', 'other', '#9E9E9E'),
            ]),
            $employees ?? new FakeEmployeeRepository([
                $this->employee(1, 'Иванов Иван Иванович', EmployeeStatus::ACTIVE, 'Бухгалтер'),
                $this->employee(2, 'Петров Пётр Петрович', EmployeeStatus::ACTIVE, 'Менеджер'),
            ]),
            new NoopAuditService(),
        );
    }

    private function employee(
        int $id,
        string $fullName,
        EmployeeStatus $status = EmployeeStatus::ACTIVE,
        string $position = 'Специалист',
    ): Employee {
        $employee = new Employee(
            $fullName,
            $position,
            new DateTimeImmutable('2024-01-01'),
            100_000,
            'RUB',
            10,
            $status,
        );
        (new ReflectionProperty(Employee::class, 'id'))->setValue($employee, $id);

        return $employee;
    }

    /**
     * @return array{employeeId: int, typeId: int, startDate: string, endDate: string, comment: string}
     */
    private function payload(int $employeeId, int $typeId, string $from, string $to): array
    {
        return [
            'employeeId' => $employeeId,
            'typeId' => $typeId,
            'startDate' => $from,
            'endDate' => $to,
            'comment' => 'тест',
        ];
    }
}

final class FakeAbsenceRepository implements AbsenceRepositoryInterface
{
    /** @var array<int, Absence> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?Absence
    {
        $absence = $this->items[$id] ?? null;

        return $absence !== null && !$absence->isDeleted() ? $absence : null;
    }

    public function findOverlapping(
        int $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $exceptId = null,
    ): ?Absence {
        foreach ($this->items as $id => $absence) {
            if ($absence->isDeleted() || $absence->getEmployeeId() !== $employeeId) {
                continue;
            }
            if ($exceptId !== null && $id === $exceptId) {
                continue;
            }
            if ($absence->overlaps($startDate, $endDate)) {
                return $absence;
            }
        }

        return null;
    }

    public function findAll(array $filters = []): array
    {
        $result = array_values(array_filter(
            $this->items,
            static fn(Absence $absence): bool => !$absence->isDeleted(),
        ));

        return $result;
    }

    public function countByType(int $typeId): int
    {
        return count(array_filter(
            $this->items,
            static fn(Absence $absence): bool => $absence->getTypeId() === $typeId,
        ));
    }

    public function save(Absence $absence): void
    {
        if ($absence->getId() === null) {
            (new ReflectionProperty(Absence::class, 'id'))->setValue($absence, $this->nextId++);
        }

        $this->items[(int) $absence->getId()] = $absence;
    }
}

final class FakeEmployeeRepository implements EmployeeRepositoryInterface
{
    /**
     * @param list<Employee> $items
     */
    public function __construct(
        public array $items = [],
    ) {}

    public function findById(int $id): ?Employee
    {
        foreach ($this->items as $employee) {
            if ($employee->getId() === $id) {
                return $employee;
            }
        }

        return null;
    }

    public function findByUserId(int $userId): ?Employee
    {
        foreach ($this->items as $employee) {
            if ($employee->getUserId() === $userId) {
                return $employee;
            }
        }

        return null;
    }

    public function findAll(?string $status = null, ?string $search = null, ?int $departmentId = null): array
    {
        $result = array_values(array_filter(
            $this->items,
            static fn(Employee $employee): bool => $status === null || $employee->getStatus() === $status,
        ));

        return $result;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $search = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult {
        $items = $this->findAll($status, $search, $departmentId);

        return new PaginatedResult(
            array_slice($items, $params->offset(), $params->perPage),
            count($items),
            $params->page,
            $params->perPage,
        );
    }

    public function findWorkingDuring(DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(Employee $employee): bool => $employee->worksDuring($periodStart, $periodEnd),
        ));
    }

    public function save(Employee $employee): void
    {
        if ($employee->getId() === null) {
            $id = $this->items === [] ? 1 : max(array_keys($this->items)) + 1;
            (new ReflectionProperty(Employee::class, 'id'))->setValue($employee, $id);
        }

        $this->items[] = $employee;
    }

    public function delete(Employee $employee): void
    {
        foreach ($this->items as $index => $item) {
            if ($item === $employee) {
                unset($this->items[$index]);
            }
        }
    }

    public function deleteAll(): void
    {
        $this->items = [];
    }
}

final class FakeAbsenceTypeRepository implements AbsenceTypeRepositoryInterface
{
    /** @param array<int, AbsenceType> $items */
    public function __construct(
        public array $items = [],
    ) {
        foreach ($this->items as $id => $type) {
            (new ReflectionProperty(AbsenceType::class, 'id'))->setValue($type, $id);
        }
    }

    public function findById(int $id): ?AbsenceType
    {
        return $this->items[$id] ?? null;
    }

    public function findByCode(string $code): ?AbsenceType
    {
        foreach ($this->items as $type) {
            if ($type->getCode() === $code) {
                return $type;
            }
        }

        return null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(AbsenceType $type): bool => !$onlyActive || $type->isActive(),
        ));
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        foreach ($this->items as $id => $type) {
            if ($exceptId !== null && $id === $exceptId) {
                continue;
            }
            if ($type->getCode() === $code) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = 0;
        foreach ($this->items as $type) {
            $max = max($max, $type->getSortOrder());
        }

        return $max;
    }

    public function save(AbsenceType $type): void
    {
        if ($type->getId() === null) {
            $id = $this->items === [] ? 1 : max(array_keys($this->items)) + 1;
            (new ReflectionProperty(AbsenceType::class, 'id'))->setValue($type, $id);
        }

        $this->items[(int) $type->getId()] = $type;
    }

    public function delete(AbsenceType $type): void
    {
        unset($this->items[(int) $type->getId()]);
    }
}
