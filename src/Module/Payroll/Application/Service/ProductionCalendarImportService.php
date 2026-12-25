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

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarExternalCache;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Enum\ProductionCalendarSource;
use App\Module\Payroll\Domain\Exception\ProductionCalendarSourceUnavailableException;
use App\Module\Payroll\Domain\Repository\ProductionCalendarExternalCacheRepositoryInterface;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarImportServiceInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarSourceInterface;
use App\Module\Payroll\Domain\ValueObject\ProductionCalendarSourceData;
use App\Module\Payroll\Infrastructure\Calendar\ProductionCalendarForecastGenerator;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

use function abs;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function is_array;
use function is_finite;
use function is_numeric;
use function is_string;
use function ksort;
use function mb_strlen;
use function mb_substr;
use function round;
use function sprintf;
use function trim;

final readonly class ProductionCalendarImportService implements ProductionCalendarImportServiceInterface
{
    private const ENTITY_TYPE = 'payroll_calendar';
    private const CACHE_TTL_DAYS = 30;
    private const FORECAST_TTL_DAYS = 7;
    private const FORECAST_WARNING = 'Официальный производственный календарь на %d год ещё не опубликован — сформирован прогноз по ТК РФ (без переносов выходных).';

    /**
     * @param list<ProductionCalendarSourceInterface> $sources Источники в порядке приоритета.
     */
    public function __construct(
        private array $sources,
        private ProductionCalendarForecastGenerator $forecast,
        private ProductionCalendarRepositoryInterface $calendar,
        private ProductionCalendarExternalCacheRepositoryInterface $cache,
        private LoggerInterface $logger,
        private AuditServiceInterface $audit,
    ) {
    }

    public function preview(int $year, bool $force = false, ?string $userId = null): array
    {
        $data = $this->loadData($year, $force, $userId);
        $incoming = [];
        foreach ($data->days as $day) {
            $incoming[$day['date']->format('Y-m-d')] = $day;
        }

        $conflictingDates = [];
        foreach ($this->calendar->findByYear($year) as $existing) {
            if (!$existing->isOverride()) {
                continue;
            }
            $key = $existing->getDate()->format('Y-m-d');
            $candidate = $incoming[$key] ?? null;
            if ($candidate === null) {
                continue;
            }
            if (!self::sameDay(
                $existing->getDayType(),
                $existing->getHours(),
                $existing->getNote(),
                $candidate['dayType'],
                $candidate['hours'],
                $candidate['note'],
            )) {
                $conflictingDates[] = $key;
            }
        }
        sort($conflictingDates);

        $counts = self::summarize($data->days);
        $fetchedAt = $data->fetchedAt ?? new DateTimeImmutable();

        return [
            'year' => $year,
            'source' => $data->source,
            'fromCache' => $data->fromCache,
            'fetchedAt' => $fetchedAt->format(DATE_ATOM),
            'forecast' => $data->forecast,
            ...$counts,
            'conflictsCount' => count($conflictingDates),
            'conflictingDates' => $conflictingDates,
            'warnings' => $data->warnings,
        ];
    }

    public function sync(
        int $year,
        bool $force = false,
        bool $overwriteOverrides = false,
        ?string $userId = null,
    ): array {
        $data = $this->loadData($year, $force, $userId);
        $existing = [];
        foreach ($this->calendar->findByYear($year) as $day) {
            $existing[$day->getDate()->format('Y-m-d')] = $day;
        }

        $marker = $data->forecast ? ProductionCalendarSource::FORECAST : ProductionCalendarSource::EXTERNAL;
        $changed = [];
        $updated = 0;
        $skippedOverrides = 0;

        foreach ($data->days as $item) {
            $key = $item['date']->format('Y-m-d');
            $entity = $existing[$key] ?? null;
            if ($entity === null) {
                $changed[] = new ProductionCalendarDay(
                    $item['date'],
                    ProductionCalendarDayType::from($item['dayType'])->isWorking(),
                    $item['note'],
                    $item['dayType'],
                    $item['hours'],
                    $marker,
                    false,
                );
                $updated++;
                continue;
            }

            if ($entity->isOverride() && !$overwriteOverrides) {
                $skippedOverrides++;
                continue;
            }

            if (
                $entity->getDayType() === $item['dayType']
                && abs($entity->getHours() - $item['hours']) < 0.0001
                && $entity->getNote() === $item['note']
                && $entity->getSource() === $marker->value
                && !$entity->isOverride()
            ) {
                continue;
            }

            $entity->change(
                $item['dayType'],
                $item['hours'],
                $item['note'],
                true,
                $marker,
                false,
            );
            $changed[] = $entity;
            $updated++;
        }

        if ($changed !== []) {
            $this->calendar->saveDays($changed);
        }

        $fetchedAt = $data->fetchedAt ?? new DateTimeImmutable();
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $year,
            AuditAction::Sync,
            null,
            [
                'year' => $year,
                'action' => 'sync',
                'source' => $data->source,
                'fromCache' => $data->fromCache,
                'forecast' => $data->forecast,
                'updated' => $updated,
                'skippedOverrides' => $skippedOverrides,
                'overwriteOverrides' => $overwriteOverrides,
                'force' => $force,
            ],
        );

        return [
            'days' => $this->calendar->findByYear($year),
            'source' => $data->source,
            'fromCache' => $data->fromCache,
            'fetchedAt' => $fetchedAt->format(DATE_ATOM),
            'forecast' => $data->forecast,
            'updated' => $updated,
            'skippedOverrides' => $skippedOverrides,
            'warnings' => $data->warnings,
        ];
    }

    public function yearMetadata(int $year, array $days): array
    {
        $overridesCount = 0;
        $sources = [];
        foreach ($days as $day) {
            if ($day->isOverride()) {
                $overridesCount++;
            }
            $sources[$day->getSource()] = true;
        }

        $cache = $this->cache->findByYear($year);
        if ($cache !== null) {
            return [
                'source' => $cache->getSource(),
                'fetchedAt' => $cache->getFetchedAt()->format(DATE_ATOM),
                'forecast' => $cache->isForecast(),
                'overridesCount' => $overridesCount,
            ];
        }

        if ($overridesCount > 0 || isset($sources[ProductionCalendarSource::MANUAL->value])) {
            $source = ProductionCalendarSource::MANUAL->value;
            $forecast = false;
        } elseif (isset($sources[ProductionCalendarSource::FORECAST->value])) {
            $source = 'forecast';
            $forecast = true;
        } elseif (isset($sources[ProductionCalendarSource::EXTERNAL->value])) {
            $source = ProductionCalendarSource::EXTERNAL->value;
            $forecast = false;
        } else {
            $source = ProductionCalendarSource::BASE->value;
            $forecast = false;
        }

        return [
            'source' => $source,
            'fetchedAt' => null,
            'forecast' => $forecast,
            'overridesCount' => $overridesCount,
        ];
    }

    private function loadData(int $year, bool $force, ?string $userId): ProductionCalendarSourceData
    {
        $now = new DateTimeImmutable();
        $cache = $this->cache->findByYear($year);
        if (!$force && $cache !== null && !$cache->isExpired($now)) {
            $cachedDays = $this->daysFromCache($year, $cache);
            if ($cachedDays !== []) {
                $warnings = $cache->isForecast() ? [sprintf(self::FORECAST_WARNING, $year)] : [];

                return new ProductionCalendarSourceData(
                    $cache->getSource(),
                    $cachedDays,
                    $cache->isForecast(),
                    $warnings,
                    true,
                    $cache->getFetchedAt(),
                );
            }
        }

        $warnings = [];
        $fetched = null;

        foreach ($this->sources as $source) {
            if (!$source->isAvailable()) {
                $this->logger->info('Production calendar source skipped (not configured).', [
                    'source' => $source->getName(),
                    'year' => $year,
                ]);
                continue;
            }

            try {
                $rawDays = $source->fetch($year);
                $normalized = $this->normalizeDays($year, $rawDays);
                $fetched = new ProductionCalendarSourceData(
                    $source->getName(),
                    $normalized,
                    false,
                    [],
                    false,
                    $now,
                );
                break;
            } catch (Throwable $exception) {
                $this->logger->warning('Production calendar source failed.', [
                    'source' => $source->getName(),
                    'year' => $year,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($fetched === null) {
            $currentYear = (int) $now->format('Y');
            if ($year > $currentYear) {
                $forecastDays = $this->normalizeDays($year, $this->forecast->generate($year));
                $warnings[] = sprintf(self::FORECAST_WARNING, $year);
                $fetched = new ProductionCalendarSourceData(
                    'forecast',
                    $forecastDays,
                    true,
                    $warnings,
                    false,
                    $now,
                );
            } else {
                throw ProductionCalendarSourceUnavailableException::forYear($year);
            }
        }

        $expiresAt = $this->expiresAt($year, (int) $now->format('Y'), $fetched->forecast, $now);
        $serialized = $this->daysToCache($fetched->days);
        if ($cache === null) {
            $cache = new ProductionCalendarExternalCache(
                $year,
                $fetched->source,
                $serialized,
                $now,
                $expiresAt,
                $fetched->forecast,
                $userId,
            );
        } else {
            $cache->update(
                $fetched->source,
                $serialized,
                $now,
                $expiresAt,
                $fetched->forecast,
                $userId,
            );
        }
        $this->cache->save($cache);

        return $fetched;
    }

    private function expiresAt(int $year, int $currentYear, bool $forecast, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($forecast) {
            return $now->modify('+' . self::FORECAST_TTL_DAYS . ' days');
        }
        if ($year < $currentYear) {
            return null;
        }

        return $now->modify('+' . self::CACHE_TTL_DAYS . ' days');
    }

    /**
     * @return list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    private function daysFromCache(int $year, ProductionCalendarExternalCache $cache): array
    {
        $days = [];
        foreach ($cache->getDays() as $item) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $item['date'], new DateTimeZone('UTC'));
            if ($date === false || $date->format('Y-m-d') !== $item['date']) {
                return [];
            }
            $dayType = ProductionCalendarDayType::tryFrom($item['dayType']);
            if ($dayType === null) {
                return [];
            }
            $days[] = [
                'date' => $date,
                'dayType' => $dayType->value,
                'hours' => $item['hours'],
                'note' => $item['note'],
            ];
        }

        try {
            return $this->normalizeDays($year, $days);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param array<array-key, mixed> $rawDays
     * @return list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    private function normalizeDays(int $year, array $rawDays): array
    {
        $byDate = [];
        foreach ($rawDays as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Calendar source returned a malformed day.');
            }
            $date = $item['date'] ?? null;
            if (!$date instanceof DateTimeImmutable) {
                throw new RuntimeException('Calendar source returned a day without a date.');
            }
            if ((int) $date->format('Y') !== $year) {
                throw new RuntimeException(sprintf('Calendar date %s does not belong to year %d.', $date->format('Y-m-d'), $year));
            }
            $key = $date->format('Y-m-d');
            if (isset($byDate[$key])) {
                throw new RuntimeException(sprintf('Duplicate calendar date %s.', $key));
            }
            $dayTypeRaw = $item['dayType'] ?? null;
            $dayType = is_string($dayTypeRaw) ? ProductionCalendarDayType::tryFrom($dayTypeRaw) : null;
            if ($dayType === null) {
                throw new RuntimeException('Calendar source returned an unknown day type.');
            }
            $rawHours = $item['hours'] ?? null;
            if ($rawHours === null || $rawHours === '') {
                $hours = $dayType->defaultHours();
            } elseif (is_numeric($rawHours)) {
                $hours = (float) $rawHours;
            } else {
                throw new RuntimeException('Calendar source returned invalid hours.');
            }
            if (!is_finite($hours) || $hours < 0.0 || $hours > 24.0) {
                throw new RuntimeException('Calendar hours must be between 0 and 24.');
            }
            $note = $item['note'] ?? null;
            if (is_string($note)) {
                $note = trim($note);
                if ($note === '') {
                    $note = null;
                } elseif (mb_strlen($note) > 255) {
                    $note = mb_substr($note, 0, 255);
                }
            } else {
                $note = null;
            }

            $byDate[$key] = [
                'date' => $date->setTime(0, 0, 0),
                'dayType' => $dayType->value,
                'hours' => round($hours, 2),
                'note' => $note,
            ];
        }

        $expected = (($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0) ? 366 : 365;
        if (count($byDate) !== $expected) {
            throw new RuntimeException(sprintf(
                'Calendar for %d must contain %d days, got %d.',
                $year,
                $expected,
                count($byDate),
            ));
        }
        ksort($byDate);

        return array_values($byDate);
    }

    /**
     * @param list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}> $days
     * @return list<array{date: string, dayType: string, hours: float, note: string|null}>
     */
    private function daysToCache(array $days): array
    {
        return array_map(
            static fn(array $day): array => [
                'date' => $day['date']->format('Y-m-d'),
                'dayType' => $day['dayType'],
                'hours' => $day['hours'],
                'note' => $day['note'],
            ],
            $days,
        );
    }

    /**
     * @param list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}> $days
     * @return array{totalDays: int, workingDays: int, weekendDays: int, holidayDays: int, shortenedDays: int, totalHours: float}
     */
    private static function summarize(array $days): array
    {
        $working = 0;
        $weekend = 0;
        $holiday = 0;
        $shortened = 0;
        $hours = 0.0;
        foreach ($days as $day) {
            $type = ProductionCalendarDayType::from($day['dayType']);
            if ($type->isWorking()) {
                $working++;
            }
            if ($type === ProductionCalendarDayType::WEEKEND) {
                $weekend++;
            } elseif ($type === ProductionCalendarDayType::HOLIDAY) {
                $holiday++;
            } elseif ($type === ProductionCalendarDayType::SHORTENED) {
                $shortened++;
            }
            $hours += $day['hours'];
        }

        return [
            'totalDays' => count($days),
            'workingDays' => $working,
            'weekendDays' => $weekend,
            'holidayDays' => $holiday,
            'shortenedDays' => $shortened,
            'totalHours' => round($hours, 2),
        ];
    }

    private static function sameDay(
        string $leftType,
        float $leftHours,
        ?string $leftNote,
        string $rightType,
        float $rightHours,
        ?string $rightNote,
    ): bool {
        return $leftType === $rightType
            && abs($leftHours - $rightHours) < 0.0001
            && $leftNote === $rightNote;
    }
}
