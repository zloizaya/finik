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

namespace App\Module\Export\Domain\Service;

use DateTimeImmutable;

interface ExportServiceInterface
{
    /**
     * @return list<array{
     *     date: string,
     *     amount: int,
     *     counterparty: string|null,
     *     purpose: string|null,
     *     vatRate: int|null
     * }>
     */
    public function collect(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Экспорт в выбранном формате (из настроек export.format: CSV/JSON).
     *
     * @param string|null $format Переопределение формата ('csv'|'json'); если null — из настроек export.format.
     */
    public function export(DateTimeImmutable $from, DateTimeImmutable $to, ?string $format = null): string;

    /**
     * Форматирует произвольный набор строк в CSV/JSON — общий сериализатор
     * для экспортов других модулей (например, реестра документов).
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string> $columns
     * @param string|null $format 'csv'|'json'; если null — из настроек export.format
     */
    public function formatRows(array $rows, array $columns, ?string $format = null): string;
}