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

namespace App\Module\Bank\Domain\Service;

use App\Module\Bank\Domain\Exception\BankInvalidPeriodException;
use DateTimeImmutable;

interface BankStatementSyncServiceInterface
{
    public function syncConnection(
        int $connectionId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): BankStatementSyncResult;

    /**
     * Синхронизация всех активных подключений.
     *
     * @return list<array{connectionId: int, result: BankStatementSyncResult}>
     */
    public function syncAllActive(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Проверка периода синхронизации без её выполнения — нужна при постановке
     * задачи в очередь, чтобы нелепый период отсекался сразу, а не падал в воркере.
     *
     * @throws BankInvalidPeriodException
     */
    public function validatePeriod(DateTimeImmutable $from, DateTimeImmutable $to): void;
}