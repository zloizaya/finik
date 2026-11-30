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

namespace App\Module\Job\Application\Handler;

use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Синхронизация банковской выписки в фоне.
 *
 * Payload: `{connectionId: int, from: 'Y-m-d', to: 'Y-m-d'}`. Тот же контракт,
 * что у `POST /bank/statements/sync` (async-режим) и `bank:statement:sync`.
 */
#[\App\Shared\Module\RequiresModule('bank')]
final readonly class BankStatementSyncJobHandler implements JobHandlerInterface
{
    public function __construct(
        private BankStatementSyncServiceInterface $syncService,
    ) {
    }

    public function getType(): JobType
    {
        return JobType::BankStatementSync;
    }

    public function handle(array $payload): array
    {
        $connectionId = (int) ($payload['connectionId'] ?? 0);
        $from = $this->parseDate($payload, 'from');
        $to = $this->parseDate($payload, 'to');

        if ($connectionId < 1) {
            throw new InvalidArgumentException('Payload key "connectionId" is required.');
        }

        $result = $this->syncService->syncConnection($connectionId, $from, $to);

        return [
            'connectionId' => $connectionId,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ] + $result->toArray();
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function parseDate(array $payload, string $key): DateTimeImmutable
    {
        $value = $payload[$key] ?? null;

        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException("Payload key \"{$key}\" is required.");
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        if ($date === false) {
            throw new InvalidArgumentException("Payload key \"{$key}\" must be a Y-m-d date.");
        }

        return $date;
    }
}
