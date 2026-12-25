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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use DateTimeImmutable;

interface ProductionCalendarServiceInterface
{
    /** @return list<ProductionCalendarDay> */
    public function findYear(int $year): array;

    /**
     * @param list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}> $days
     * @return list<ProductionCalendarDay>
     */
    public function replaceYear(int $year, array $days): array;

    /**
     * Массово изменить тип дней года.
     *
     * @param list<DateTimeImmutable> $dates
     * @return array{days: list<ProductionCalendarDay>, affectedCount: int}
     */
    public function bulkUpdate(int $year, array $dates, ProductionCalendarDayType $action, ?string $note = null): array;

    /**
     * Сбросить выбранные дни (или весь год, если `$dates` пуст) к эталону.
     *
     * @param list<DateTimeImmutable>|null $dates
     * @return array{days: list<ProductionCalendarDay>, affectedCount: int}
     */
    public function resetYear(int $year, ?array $dates = null): array;
}
