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
use App\Module\Auth\Domain\Entity\User;
use App\Tests\Unit\Auth\Stub\InMemoryUserRepository;
use App\Tests\Unit\Auth\Stub\NoopAuditService;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function array_column;
use function array_filter;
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

        self::assertSame(2, $other->getUserId());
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
        self::assertTrue($calendar['days'][0]['isStart']);
        self::assertTrue($calendar['days'][2]['isEnd']);
        self::assertCount(2, $calendar['employees']);
    }

    public function testInactiveTypeCannotBeUsedForNewAbsence(): void
    {
        $inactive = new AbsenceType('Архив', 'archived', '#999999', 30, false);
        $typeRepository = new FakeAbsenceTypeRepository([1 => $inactive]);
        $service = $this->service(new FakeAbsenceRepository(), $typeRepository);

        $this->expectException(\InvalidArgumentException::class);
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
    ): AbsenceService {
        $users = new InMemoryUserRepository();
        $users->save(new User('first@example.com', 'hash'));
        $users->save(new User('second@example.com', 'hash'));

        return new AbsenceService(
            $absences ?? new FakeAbsenceRepository(),
            $types ?? new FakeAbsenceTypeRepository([
                1 => new AbsenceType('Отпуск', 'vacation', '#4CAF50'),
                2 => new AbsenceType('Иное', 'other', '#9E9E9E'),
            ]),
            $users,
            new NoopAuditService(),
        );
    }

    /**
     * @return array{userId: int, typeId: int, startDate: string, endDate: string, comment: string}
     */
    private function payload(int $userId, int $typeId, string $from, string $to): array
    {
        return [
            'userId' => $userId,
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
        int $userId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $exceptId = null,
    ): ?Absence {
        foreach ($this->items as $id => $absence) {
            if ($absence->isDeleted() || $absence->getUserId() !== $userId) {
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
