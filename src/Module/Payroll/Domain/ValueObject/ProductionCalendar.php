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

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use DateTimeImmutable;

/**
 * Производственный календарь одного года (карта Y-m-d => день).
 */
final readonly class ProductionCalendar
{
    /** @param array<string, ProductionCalendarDay> $days */
    private function __construct(
        private array $days,
        public int $year,
    ) {
    }

    /**
     * @param list<ProductionCalendarDay> $days
     */
    public static function fromDays(int $year, array $days): self
    {
        $map = [];
        foreach ($days as $day) {
            $map[$day->getDate()->format('Y-m-d')] = $day;
        }

        return new self($map, $year);
    }

    public function hasDay(DateTimeImmutable $date): bool
    {
        return isset($this->days[$date->format('Y-m-d')]);
    }

    /**
     * Число рабочих дней в диапазоне включительно. Пропуск любого дня
     * календаря приводит к ProductionCalendarMissingException (не угадываем).
     */
    public function workingDaysBetween(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        if ($start > $end) {
            return 0;
        }

        $count = 0;
        $cursor = $start->setTime(0, 0, 0);
        $last = $end->setTime(0, 0, 0);

        while ($cursor <= $last) {
            $key = $cursor->format('Y-m-d');
            $day = $this->days[$key] ?? null;
            if ($day === null) {
                throw ProductionCalendarMissingException::forDate($cursor);
            }
            if ($day->isWorking()) {
                $count++;
            }
            $cursor = $cursor->modify('+1 day');
        }

        return $count;
    }
}
