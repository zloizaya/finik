<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Application\Service\ProductionCalendarService;
use App\Module\Payroll\Domain\Entity\ProductionCalendarBaseDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Exception\ProductionCalendarBaseMissingException;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;

final class ProductionCalendarServiceTest extends Unit
{
    public function testLegacyConstructorNormalizesDayTypeHoursAndFlag(): void
    {
        $working = new ProductionCalendarDay(new DateTimeImmutable('2026-01-05'), true);
        self::assertSame('working', $working->getDayType());
        self::assertSame(8.0, $working->getHours());
        self::assertTrue($working->isWorking());

        $weekend = new ProductionCalendarDay(new DateTimeImmutable('2026-01-04'), false);
        self::assertSame('weekend', $weekend->getDayType());
        self::assertSame(0.0, $weekend->getHours());
        self::assertFalse($weekend->isWorking());

        $shortened = new ProductionCalendarDay(
            new DateTimeImmutable('2026-11-03'),
            true,
            '  Перед праздником  ',
            ProductionCalendarDayType::SHORTENED,
        );
        self::assertSame('shortened', $shortened->getDayType());
        self::assertSame(7.0, $shortened->getHours());
        self::assertTrue($shortened->isWorking());
        self::assertSame('Перед праздником', $shortened->getNote());

        $override = new ProductionCalendarDay(
            new DateTimeImmutable('2026-11-04'),
            true,
            null,
            ProductionCalendarDayType::SHORTENED,
            6.5,
        );
        self::assertSame(6.5, $override->getHours());
    }

    public function testBulkUpdateCreatesUpdatesAndCountsAffectedDays(): void
    {
        $repo = new InMemoryCalendarRepository(
            [
                new ProductionCalendarDay(new DateTimeImmutable('2026-01-01'), false, 'Старый'),
                new ProductionCalendarDay(new DateTimeImmutable('2026-01-02'), true),
            ],
            [],
        );
        $service = new ProductionCalendarService($repo, $this->createMock(AuditServiceInterface::class));

        $result = $service->bulkUpdate(
            2026,
            [new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-03')],
            ProductionCalendarDayType::HOLIDAY,
            'Праздник',
        );

        self::assertSame(2, $result['affectedCount']);
        $byDate = [];
        foreach ($result['days'] as $day) {
            $byDate[$day->getDate()->format('Y-m-d')] = $day;
        }
        self::assertSame('holiday', $byDate['2026-01-01']->getDayType());
        self::assertSame(0.0, $byDate['2026-01-01']->getHours());
        self::assertFalse($byDate['2026-01-01']->isWorking());
        self::assertSame('Праздник', $byDate['2026-01-01']->getNote());
        self::assertSame('working', $byDate['2026-01-02']->getDayType());
        self::assertSame('holiday', $byDate['2026-01-03']->getDayType());
        self::assertCount(3, $result['days']);
    }

    public function testBulkUpdateRejectsForeignYearAndDuplicates(): void
    {
        $repo = new InMemoryCalendarRepository([], []);
        $service = new ProductionCalendarService($repo, $this->createMock(AuditServiceInterface::class));

        try {
            $service->bulkUpdate(
                2026,
                [new DateTimeImmutable('2027-01-01')],
                ProductionCalendarDayType::WORKING,
            );
            self::fail('Expected InvalidArgumentException for foreign year.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('year 2026', $exception->getMessage());
        }

        try {
            $service->bulkUpdate(
                2026,
                [new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01')],
                ProductionCalendarDayType::WORKING,
            );
            self::fail('Expected InvalidArgumentException for duplicate date.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Duplicate calendar date 2026-01-01', $exception->getMessage());
        }
    }

    public function testResetWholeYearAndSelectedDatesFromBase(): void
    {
        $base = [
            new ProductionCalendarBaseDay(new DateTimeImmutable('2026-01-03'), ProductionCalendarDayType::WEEKEND),
            new ProductionCalendarBaseDay(new DateTimeImmutable('2026-01-04'), ProductionCalendarDayType::WEEKEND),
        ];
        $repo = new InMemoryCalendarRepository(
            [
                new ProductionCalendarDay(new DateTimeImmutable('2026-01-03'), true, 'Рабочая суббота'),
                new ProductionCalendarDay(new DateTimeImmutable('2026-01-04'), true, 'Рабочая суббота'),
            ],
            [2026 => $base],
        );
        $service = new ProductionCalendarService($repo, $this->createMock(AuditServiceInterface::class));

        $selected = $service->resetYear(2026, [new DateTimeImmutable('2026-01-03')]);
        self::assertSame(1, $selected['affectedCount']);
        self::assertSame('weekend', $selected['days'][0]->getDayType());
        self::assertSame(0.0, $selected['days'][0]->getHours());
        self::assertFalse($selected['days'][0]->isWorking());
        self::assertTrue($selected['days'][1]->isWorking());

        $whole = $service->resetYear(2026);
        self::assertSame(2, $whole['affectedCount']);
        self::assertSame('weekend', $whole['days'][1]->getDayType());
        self::assertFalse($whole['days'][1]->isWorking());
    }

    public function testResetMissingBaseThrowsCalendarBaseMissing(): void
    {
        $repo = new InMemoryCalendarRepository([], []);
        $service = new ProductionCalendarService($repo, $this->createMock(AuditServiceInterface::class));

        try {
            $service->resetYear(2099);
            self::fail('Expected ProductionCalendarBaseMissingException.');
        } catch (ProductionCalendarBaseMissingException $exception) {
            self::assertSame(
                ['code' => 'calendar_base_missing', 'year' => 2099],
                $exception->toErrorData(),
            );
        }
    }
}

final class InMemoryCalendarRepository implements ProductionCalendarRepositoryInterface
{
    /**
     * @param list<ProductionCalendarDay> $days
     * @param array<int, list<ProductionCalendarBaseDay>> $baseDays
     */
    public function __construct(
        private array $days,
        private array $baseDays,
    ) {
    }

    public function findByYear(int $year): array
    {
        $prefix = sprintf('%04d-', $year);
        $result = [];
        foreach ($this->days as $day) {
            if (str_starts_with($day->getDate()->format('Y-m-d'), $prefix)) {
                $result[] = $day;
            }
        }
        usort(
            $result,
            static fn(ProductionCalendarDay $left, ProductionCalendarDay $right): int =>
                $left->getDate() <=> $right->getDate(),
        );

        return $result;
    }

    public function replaceYear(int $year, array $days): void
    {
        $prefix = sprintf('%04d-', $year);
        $remaining = [];
        foreach ($this->days as $day) {
            if (!str_starts_with($day->getDate()->format('Y-m-d'), $prefix)) {
                $remaining[] = $day;
            }
        }
        $this->days = [...$remaining, ...$days];
    }

    public function findBaseByYear(int $year): array
    {
        return $this->baseDays[$year] ?? [];
    }

    public function saveDays(array $days): void
    {
        $keys = [];
        foreach ($days as $day) {
            $keys[$day->getDate()->format('Y-m-d')] = true;
        }
        $remaining = [];
        foreach ($this->days as $existing) {
            if (!isset($keys[$existing->getDate()->format('Y-m-d')])) {
                $remaining[] = $existing;
            }
        }
        $this->days = [...$remaining, ...$days];
    }
}
