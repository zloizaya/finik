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
use App\Module\Payroll\Domain\Entity\ProductionCalendarBaseDay;
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Enum\ProductionCalendarSource;
use App\Module\Payroll\Domain\Exception\ProductionCalendarBaseMissingException;
use App\Module\Payroll\Domain\Repository\ProductionCalendarRepositoryInterface;
use App\Module\Payroll\Domain\Service\ProductionCalendarServiceInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function count;
use function sprintf;

final readonly class ProductionCalendarService implements ProductionCalendarServiceInterface
{
    private const ENTITY_TYPE = 'payroll_calendar';

    public function __construct(
        private ProductionCalendarRepositoryInterface $calendar,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findYear(int $year): array
    {
        return $this->calendar->findByYear($year);
    }

    public function replaceYear(int $year, array $days): array
    {
        $baseMap = [];
        foreach ($this->calendar->findBaseByYear($year) as $baseDay) {
            $baseMap[$baseDay->getDate()->format('Y-m-d')] = $baseDay;
        }

        $entities = [];
        $seen = [];

        foreach ($days as $index => $item) {
            $date = $item['date']->setTime(0, 0, 0);
            self::assertYear($date, $year, sprintf('days[%d].date', $index));
            $key = $date->format('Y-m-d');
            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate calendar date %s.', $key));
            }
            $seen[$key] = true;

            $dayType = ProductionCalendarDayType::from($item['dayType']);
            $hours = ProductionCalendarBaseDay::normalizeHours($item['hours'], $dayType);
            $note = ProductionCalendarBaseDay::normalizeNote($item['note']);
            $base = $baseMap[$key] ?? null;
            $matchesBase = $base !== null && self::matchesBase($base, $dayType, (float) $hours, $note);
            $entities[] = new ProductionCalendarDay(
                $date,
                $dayType->isWorking(),
                $note,
                $dayType,
                (float) $hours,
                $matchesBase ? ProductionCalendarSource::BASE : ProductionCalendarSource::MANUAL,
                !$matchesBase,
            );
        }

        $this->calendar->replaceYear($year, $entities);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $year,
            AuditAction::Update,
            null,
            ['year' => $year, 'days' => count($entities)],
        );

        return $this->calendar->findByYear($year);
    }

    public function bulkUpdate(int $year, array $dates, ProductionCalendarDayType $action, ?string $note = null): array
    {
        $normalizedDates = $this->normalizeDates($year, $dates, 'dates');
        $existing = [];
        foreach ($this->calendar->findByYear($year) as $day) {
            $existing[$day->getDate()->format('Y-m-d')] = $day;
        }

        $changed = [];
        foreach ($normalizedDates as $date) {
            $key = $date->format('Y-m-d');
            $entity = $existing[$key] ?? null;
            if ($entity !== null) {
                $entity->change(
                    $action,
                    null,
                    $note,
                    true,
                    ProductionCalendarSource::MANUAL,
                    true,
                );
                $changed[] = $entity;
                continue;
            }
            $changed[] = new ProductionCalendarDay(
                $date,
                $action->isWorking(),
                $note,
                $action,
                null,
                ProductionCalendarSource::MANUAL,
                true,
            );
        }

        $this->calendar->saveDays($changed);
        $affectedCount = count($changed);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $year,
            AuditAction::Update,
            null,
            [
                'year' => $year,
                'action' => $action->value,
                'dates' => count($normalizedDates),
                'affectedCount' => $affectedCount,
                'note' => $note,
            ],
        );

        return [
            'days' => $this->calendar->findByYear($year),
            'affectedCount' => $affectedCount,
        ];
    }

    public function resetYear(int $year, ?array $dates = null): array
    {
        $baseDays = $this->calendar->findBaseByYear($year);
        if ($baseDays === []) {
            throw ProductionCalendarBaseMissingException::forYear($year);
        }

        if ($dates === null || $dates === []) {
            $entities = [];
            foreach ($baseDays as $baseDay) {
                $entities[] = self::fromBase($baseDay);
            }
            $this->calendar->replaceYear($year, $entities);
            $affectedCount = count($entities);
            $this->audit->log(
                self::ENTITY_TYPE,
                (string) $year,
                AuditAction::Update,
                null,
                ['year' => $year, 'reset' => 'year', 'affectedCount' => $affectedCount],
            );

            return [
                'days' => $this->calendar->findByYear($year),
                'affectedCount' => $affectedCount,
            ];
        }

        $normalizedDates = $this->normalizeDates($year, $dates, 'dates');
        $baseMap = [];
        foreach ($baseDays as $baseDay) {
            $baseMap[$baseDay->getDate()->format('Y-m-d')] = $baseDay;
        }
        $existing = [];
        foreach ($this->calendar->findByYear($year) as $day) {
            $existing[$day->getDate()->format('Y-m-d')] = $day;
        }

        $changed = [];
        foreach ($normalizedDates as $date) {
            $key = $date->format('Y-m-d');
            $base = $baseMap[$key] ?? throw ProductionCalendarBaseMissingException::forDate($year, $date);
            $entity = $existing[$key] ?? null;
            if ($entity !== null) {
                $entity->change(
                    $base->getDayTypeEnum(),
                    $base->getHours(),
                    $base->getNote(),
                    true,
                    ProductionCalendarSource::BASE,
                    false,
                );
                $changed[] = $entity;
                continue;
            }
            $changed[] = self::fromBase($base);
        }

        $this->calendar->saveDays($changed);
        $affectedCount = count($changed);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $year,
            AuditAction::Update,
            null,
            ['year' => $year, 'reset' => 'dates', 'affectedCount' => $affectedCount],
        );

        return [
            'days' => $this->calendar->findByYear($year),
            'affectedCount' => $affectedCount,
        ];
    }

    /**
     * @param list<DateTimeImmutable> $dates
     * @return list<DateTimeImmutable>
     */
    private function normalizeDates(int $year, array $dates, string $field): array
    {
        $normalized = [];
        $seen = [];
        foreach ($dates as $index => $date) {
            $normalizedDate = $date->setTime(0, 0, 0);
            self::assertYear($normalizedDate, $year, sprintf('%s[%d]', $field, $index));
            $key = $normalizedDate->format('Y-m-d');
            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate calendar date %s.', $key));
            }
            $seen[$key] = true;
            $normalized[] = $normalizedDate;
        }

        return $normalized;
    }

    private static function assertYear(DateTimeImmutable $date, int $year, string $field): void
    {
        if ((int) $date->format('Y') !== $year) {
            throw new InvalidArgumentException(sprintf(
                '%s must belong to year %d.',
                $field,
                $year,
            ));
        }
    }

    private static function matchesBase(
        ProductionCalendarBaseDay $base,
        ProductionCalendarDayType $type,
        float $hours,
        ?string $note,
    ): bool {
        return $base->getDayType() === $type->value
            && abs($base->getHours() - $hours) < 0.0001
            && $base->getNote() === $note
            && $base->isWorking() === $type->isWorking();
    }

    private static function fromBase(ProductionCalendarBaseDay $baseDay): ProductionCalendarDay
    {
        return new ProductionCalendarDay(
            $baseDay->getDate(),
            $baseDay->isWorking(),
            $baseDay->getNote(),
            $baseDay->getDayTypeEnum(),
            $baseDay->getHours(),
            ProductionCalendarSource::BASE,
            false,
        );
    }
}
