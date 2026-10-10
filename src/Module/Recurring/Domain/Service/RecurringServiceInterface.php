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

namespace App\Module\Recurring\Domain\Service;

use App\Module\Recurring\Domain\Entity\RecurringRule;
use App\Module\Recurring\Domain\ValueObject\RecurringRunResult;
use App\Module\Recurring\Domain\ValueObject\TransactionTemplate;
use DateTimeImmutable;

interface RecurringServiceInterface
{
    /**
     * @return list<RecurringRule>
     */
    public function findAll(?bool $isActive = null, ?string $frequency = null): array;

    public function findById(int $id): ?RecurringRule;

    public function create(
        string $name,
        string $frequency,
        int $interval,
        ?int $dayOfWeek,
        ?int $dayOfMonth,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate,
        TransactionTemplate $template,
        bool $autoCreate,
        bool $isActive = true,
    ): RecurringRule;

    /**
     * Обновление полей правила. Ключи $fields проверяются array_key_exists:
     * name, frequency, interval, dayOfWeek, dayOfMonth, startDate, endDate,
     * template, autoCreate, isActive.
     *
     * При изменении расписания (частота/интервал/дни/даты) nextRunAt пересчитывается.
     */
    public function update(int $id, array $fields): RecurringRule;

    public function delete(int $id): void;

    /**
     * Включает/выключает правило (isActive).
     */
    public function toggle(int $id, bool $isActive): RecurringRule;

    /**
     * Ручной запуск: создаёт транзакцию по шаблону датой $asOf (по умолчанию — сегодня)
     * и сдвигает nextRunAt на следующее вхождение после $asOf.
     */
    public function runNow(int $id, ?DateTimeImmutable $asOf = null): RecurringRule;

    /**
     * Обработка активных правил с autoCreate=true и nextRunAt <= asOf:
     * создаёт транзакции по шаблону для всех вхождений, обновляет nextRunAt,
     * правила, вышедшие за endDate, деактивирует. Повторный запуск не дублирует.
     *
     * @param list<int>|null $onlyRuleIds Ограничить обработку перечисленными id
     *                                     (null — обработать все подходящие правила).
     */
    public function runDue(DateTimeImmutable $asOf, ?array $onlyRuleIds = null): RecurringRunResult;

    /**
     * Все вхождения правила в диапазоне [from; to] (границы включительно,
     * с учётом endDate). Используется прогнозом кассовых разрывов.
     *
     * @return list<DateTimeImmutable>
     */
    public function occurrencesBetween(
        RecurringRule $rule,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;
}