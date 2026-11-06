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

namespace App\Module\Counterparty\Infrastructure\Repository;

use App\Module\Counterparty\Domain\Entity\CounterpartyMergeLog;
use App\Module\Counterparty\Domain\Repository\CounterpartyMergeLogRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleCounterpartyMergeLogRepository extends AbstractCycleRepository implements CounterpartyMergeLogRepositoryInterface
{
    protected function entityClass(): string
    {
        return CounterpartyMergeLog::class;
    }

    public function save(CounterpartyMergeLog $log): void
    {
        $this->persist($log);
    }

    public function findByCanonical(int $canonicalId): array
    {
        /** @var list<CounterpartyMergeLog> $logs */
        $logs = iterator_to_array(
            $this->repository()
                ->select()
                ->where('canonical_id', $canonicalId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $logs;
    }
}
