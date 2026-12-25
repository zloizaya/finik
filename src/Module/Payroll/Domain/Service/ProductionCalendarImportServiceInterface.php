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
use App\Module\Payroll\Domain\Exception\ProductionCalendarSourceUnavailableException;

interface ProductionCalendarImportServiceInterface
{
    /**
     * Предпросмотр внешнего источника с сохранением результата в кеш.
     *
     * @return array{
     *     year: int,
     *     source: string,
     *     fromCache: bool,
     *     fetchedAt: string,
     *     forecast: bool,
     *     totalDays: int,
     *     workingDays: int,
     *     weekendDays: int,
     *     holidayDays: int,
     *     shortenedDays: int,
     *     totalHours: float,
     *     conflictsCount: int,
     *     conflictingDates: list<string>,
     *     warnings: list<string>
     * }
     *
     * @throws ProductionCalendarSourceUnavailableException
     */
    public function preview(int $year, bool $force = false, ?string $userId = null): array;

    /**
     * Загрузить внешний календарь в календарь года с учётом ручных правок.
     *
     * @return array{
     *     days: list<ProductionCalendarDay>,
     *     source: string,
     *     fromCache: bool,
     *     fetchedAt: string,
     *     forecast: bool,
     *     updated: int,
     *     skippedOverrides: int,
     *     warnings: list<string>
     * }
     *
     * @throws ProductionCalendarSourceUnavailableException
     */
    public function sync(int $year, bool $force = false, bool $overwriteOverrides = false, ?string $userId = null): array;

    /**
     * Метаданные календаря года для GET-ответа.
     *
     * @param list<ProductionCalendarDay> $days
     * @return array{source: string, fetchedAt: string|null, forecast: bool, overridesCount: int}
     */
    public function yearMetadata(int $year, array $days): array;
}
