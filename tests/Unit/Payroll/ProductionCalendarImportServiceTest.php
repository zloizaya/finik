<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Application\Service\ProductionCalendarImportService;
use App\Module\Payroll\Domain\Entity\ProductionCalendarBaseDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarExternalCache;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Enum\ProductionCalendarSource;
use App\Module\Payroll\Domain\Exception\ProductionCalendarSourceUnavailableException;
use App\Module\Payroll\Domain\Repository\ProductionCalendarExternalCacheRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarSourceInterface;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarForecastGenerator;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Psr\Log\NullLogger;

final class ProductionCalendarImportServiceTest extends Unit
{
    public function testFallbackOrderUsesNextAvailableSource(): void
    {
        $first = new FakeCalendarSource('xmlcalendar.ru', true);
        $second = new FakeCalendarSource('isdayoff.ru', false);
        $third = new FakeCalendarSource('production-calendar.ru', false);
        $calendar = new ImportCalendarRepository();
        $cache = new ImportCacheRepository();
        $audit = $this->createMock(AuditServiceInterface::class);

        $service = new ProductionCalendarImportService(
            [$first, $second, $third],
            new ProductionCalendarForecastGenerator(),
            $calendar,
            $cache,
            new NullLogger(),
            $audit,
        );

        $preview = $service->preview(2025);

        self::assertSame('isdayoff.ru', $preview['source']);
        self::assertFalse($preview['fromCache']);
        self::assertFalse($preview['forecast']);
        self::assertSame(365, $preview['totalDays']);
        self::assertSame(0, $preview['conflictsCount']);
        self::assertSame([], $preview['conflictingDates']);
        self::assertSame(1, $first->calls);
        self::assertSame(1, $second->calls);
        self::assertSame(0, $third->calls);
        self::assertSame('isdayoff.ru', $cache->findByYear(2025)?->getSource());
    }

    public function testAllSourcesUnavailableThrowsReadableErrorForPastYear(): void
    {
        $service = new ProductionCalendarImportService(
            [new FakeCalendarSource('xmlcalendar.ru', true), new FakeCalendarSource('isdayoff.ru', true)],
            new ProductionCalendarForecastGenerator(),
            new ImportCalendarRepository(),
            new ImportCacheRepository(),
            new NullLogger(),
            $this->createMock(AuditServiceInterface::class),
        );

        try {
            $service->preview(2025);
            self::fail('Expected ProductionCalendarSourceUnavailableException.');
        } catch (ProductionCalendarSourceUnavailableException $exception) {
            self::assertSame(
                ['code' => 'calendar_source_unavailable', 'year' => 2025],
                $exception->toErrorData(),
            );
        }
    }

    public function testFutureYearFallsBackToForecastWithWarningAndSyncLogsAudit(): void
    {
        $year = (int) date('Y') + 2;
        $calendar = new ImportCalendarRepository();
        $cache = new ImportCacheRepository();
        $audit = $this->createMock(AuditServiceInterface::class);
        $logged = [];
        $audit->method('log')->willReturnCallback(
            static function (string $type, string $id, AuditAction $action, ?int $userId = null, array $changes = []) use (&$logged): void {
                $logged[] = ['type' => $type, 'id' => $id, 'action' => $action, 'changes' => $changes];
            },
        );
        $service = new ProductionCalendarImportService(
            [new FakeCalendarSource('xmlcalendar.ru', true)],
            new ProductionCalendarForecastGenerator(),
            $calendar,
            $cache,
            new NullLogger(),
            $audit,
        );

        $preview = $service->preview($year);
        self::assertSame('forecast', $preview['source']);
        self::assertTrue($preview['forecast']);
        self::assertNotEmpty($preview['warnings']);
        self::assertStringContainsString((string) $year, $preview['warnings'][0]);

        $result = $service->sync($year);
        self::assertSame('forecast', $result['source']);
        self::assertTrue($result['forecast']);
        self::assertSame(0, $result['skippedOverrides']);
        self::assertGreaterThan(0, $result['updated']);
        $expectedDays = (($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0) ? 366 : 365;
        self::assertCount($expectedDays, $result['days']);
        foreach ($result['days'] as $day) {
            self::assertSame(ProductionCalendarSource::FORECAST->value, $day->getSource());
            self::assertFalse($day->isOverride());
        }
        $byDate = [];
        foreach ($result['days'] as $day) {
            $byDate[$day->getDate()->format('Y-m-d')] = $day;
        }
        self::assertSame('holiday', $byDate[$year . '-01-01']->getDayType());
        self::assertSame('holiday', $byDate[$year . '-11-04']->getDayType());
        self::assertCount(1, $logged);
        self::assertSame(AuditAction::Sync, $logged[0]['action']);
        self::assertSame($year, (int) $logged[0]['id']);
        self::assertSame('forecast', $logged[0]['changes']['source']);

        $cacheRow = $cache->findByYear($year);
        self::assertNotNull($cacheRow);
        self::assertNotNull($cacheRow->getExpiresAt());
        $ttl = $cacheRow->getExpiresAt()->getTimestamp() - $cacheRow->getFetchedAt()->getTimestamp();
        self::assertEqualsWithDelta(7 * 86400, $ttl, 5);
    }

    public function testCacheTtlForceAndMetadata(): void
    {
        $pastYear = (int) date('Y') - 1;
        $currentYear = (int) date('Y');
        $source = new FakeCalendarSource('xmlcalendar.ru', false);
        $calendar = new ImportCalendarRepository();
        $cache = new ImportCacheRepository();
        $service = new ProductionCalendarImportService(
            [$source],
            new ProductionCalendarForecastGenerator(),
            $calendar,
            $cache,
            new NullLogger(),
            $this->createMock(AuditServiceInterface::class),
        );

        $past = $service->preview($pastYear);
        self::assertFalse($past['fromCache']);
        self::assertNull($cache->findByYear($pastYear)?->getExpiresAt());

        $cached = $service->preview($pastYear);
        self::assertTrue($cached['fromCache']);
        self::assertSame(1, $source->calls);

        $forced = $service->preview($pastYear, true);
        self::assertFalse($forced['fromCache']);
        self::assertSame(2, $source->calls);

        $current = $service->preview($currentYear);
        self::assertFalse($current['fromCache']);
        $row = $cache->findByYear($currentYear);
        self::assertNotNull($row?->getExpiresAt());
        $ttl = $row->getExpiresAt()->getTimestamp() - $row->getFetchedAt()->getTimestamp();
        self::assertEqualsWithDelta(30 * 86400, $ttl, 5);

        $meta = $service->yearMetadata($currentYear, $calendar->findByYear($currentYear));
        self::assertSame('xmlcalendar.ru', $meta['source']);
        self::assertFalse($meta['forecast']);
        self::assertSame(0, $meta['overridesCount']);
        self::assertNotNull($meta['fetchedAt']);
    }

    public function testSyncKeepsManualOverridesUnlessOverwriteRequestedAndIsIdempotent(): void
    {
        $year = 2025;
        $calendar = new ImportCalendarRepository();
        $existing = [];
        foreach ($this->fullYearDays($year, 'external') as $day) {
            $existing[] = $day;
        }
        $overrideDate = new DateTimeImmutable($year . '-01-01');
        foreach ($existing as $day) {
            if ($day->getDate()->format('Y-m-d') === $year . '-01-01') {
                $day->change(
                    ProductionCalendarDayType::HOLIDAY,
                    0,
                    'Ручной праздник',
                    true,
                    ProductionCalendarSource::MANUAL,
                    true,
                );
            }
        }
        $calendar->replaceYear($year, $existing);

        $source = new FakeCalendarSource('xmlcalendar.ru', false);
        $service = new ProductionCalendarImportService(
            [$source],
            new ProductionCalendarForecastGenerator(),
            $calendar,
            new ImportCacheRepository(),
            new NullLogger(),
            $this->createMock(AuditServiceInterface::class),
        );

        $preview = $service->preview($year);
        self::assertSame(1, $preview['conflictsCount']);
        self::assertSame([$year . '-01-01'], $preview['conflictingDates']);

        $first = $service->sync($year);
        self::assertSame(1, $first['skippedOverrides']);
        self::assertCount(365, $first['days']);
        $preserved = $this->findDay($first['days'], $year . '-01-01');
        self::assertSame('holiday', $preserved->getDayType());
        self::assertSame('Ручной праздник', $preserved->getNote());
        self::assertTrue($preserved->isOverride());
        self::assertSame('manual', $preserved->getSource());

        $second = $service->sync($year);
        self::assertSame(0, $second['updated']);
        self::assertCount(365, $second['days']);

        $overwritten = $service->sync($year, false, true);
        self::assertSame(0, $overwritten['skippedOverrides']);
        self::assertGreaterThanOrEqual(1, $overwritten['updated']);
        $replaced = $this->findDay($overwritten['days'], $year . '-01-01');
        self::assertSame('working', $replaced->getDayType());
        self::assertFalse($replaced->isOverride());
        self::assertSame('external', $replaced->getSource());
        self::assertCount(365, $overwritten['days']);
    }

    public function testLegacyDayConstructorDefaultsToBaseSource(): void
    {
        $day = new ProductionCalendarDay(new DateTimeImmutable('2026-01-05'), true);
        self::assertSame('base', $day->getSource());
        self::assertFalse($day->isOverride());
    }

    /**
     * @return list<ProductionCalendarDay>
     */
    private function fullYearDays(int $year, string $source): array
    {
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = new ProductionCalendarDay(
                $cursor,
                true,
                null,
                ProductionCalendarDayType::WORKING,
                8,
                $source,
                false,
            );
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    /**
     * @param list<ProductionCalendarDay> $days
     */
    private function findDay(array $days, string $date): ProductionCalendarDay
    {
        foreach ($days as $day) {
            if ($day->getDate()->format('Y-m-d') === $date) {
                return $day;
            }
        }
        self::fail('Day not found: ' . $date);
    }
}

final class FakeCalendarSource implements ProductionCalendarSourceInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly string $name,
        private readonly bool $fail,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function fetch(int $year): array
    {
        $this->calls++;
        if ($this->fail) {
            throw new \RuntimeException('source unavailable');
        }
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = [
                'date' => $cursor,
                'dayType' => 'working',
                'hours' => 8.0,
                'note' => null,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }
}

final class ImportCalendarRepository implements ProductionCalendarRepositoryInterface
{
    /** @var list<ProductionCalendarDay> */
    private array $days = [];

    /** @var list<ProductionCalendarBaseDay> */
    private array $baseDays = [];

    public function findByYear(int $year): array
    {
        $prefix = sprintf('%04d-', $year);
        $result = array_values(array_filter(
            $this->days,
            static fn(ProductionCalendarDay $day): bool => str_starts_with($day->getDate()->format('Y-m-d'), $prefix),
        ));

        return $result;
    }

    public function replaceYear(int $year, array $days): void
    {
        $prefix = sprintf('%04d-', $year);
        $this->days = array_values(array_filter(
            $this->days,
            static fn(ProductionCalendarDay $day): bool => !str_starts_with($day->getDate()->format('Y-m-d'), $prefix),
        ));
        foreach ($days as $day) {
            $this->days[] = $day;
        }
    }

    public function findBaseByYear(int $year): array
    {
        return $this->baseDays;
    }

    public function saveDays(array $days): void
    {
        $keys = [];
        foreach ($days as $day) {
            $keys[$day->getDate()->format('Y-m-d')] = $day;
        }
        $remaining = [];
        foreach ($this->days as $existing) {
            if (!isset($keys[$existing->getDate()->format('Y-m-d')])) {
                $remaining[] = $existing;
            }
        }
        $this->days = array_values(array_merge($remaining, array_values($keys)));
    }
}

final class ImportCacheRepository implements ProductionCalendarExternalCacheRepositoryInterface
{
    /** @var array<int, ProductionCalendarExternalCache> */
    private array $rows = [];

    public function findByYear(int $year): ?ProductionCalendarExternalCache
    {
        return $this->rows[$year] ?? null;
    }

    public function save(ProductionCalendarExternalCache $cache): void
    {
        $this->rows[$cache->getYear()] = $cache;
    }
}
