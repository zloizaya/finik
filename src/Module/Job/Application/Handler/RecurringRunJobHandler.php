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

use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Создание транзакций по правилам повторов.
 *
 * Payload: `{asOf: 'Y-m-d'}` (необязательно — сегодня, UTC). Идемпотентно:
 * повторный запуск не создаёт дубли.
 */
#[\App\Shared\Module\RequiresModule('recurring')]
final readonly class RecurringRunJobHandler implements JobHandlerInterface
{
    public function __construct(
        private RecurringServiceInterface $recurringService,
    ) {
    }

    public function getType(): JobType
    {
        return JobType::RecurringRun;
    }

    public function handle(array $payload): array
    {
        $rawAsOf = $payload['asOf'] ?? null;
        $asOf = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        if (is_string($rawAsOf) && $rawAsOf !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawAsOf, new DateTimeZone('UTC'));

            if ($parsed === false) {
                throw new \InvalidArgumentException('Payload key "asOf" must be a Y-m-d date.');
            }

            $asOf = $parsed;
        }

        $result = $this->recurringService->runDue($asOf);

        return ['asOf' => $asOf->format('Y-m-d')] + $result->toArray();
    }
}
