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

namespace App\Module\Uis\Infrastructure\Repository;

use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Module\Uis\Domain\Repository\UisCallLogRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function is_int;
use function is_string;
use function iterator_to_array;

final class CycleUisCallLogRepository extends AbstractCycleRepository implements UisCallLogRepositoryInterface
{
    protected function entityClass(): string
    {
        return UisCallLog::class;
    }

    public function findById(int $id): ?UisCallLog
    {
        $call = $this->repository()->findByPK($id);

        return $call instanceof UisCallLog ? $call : null;
    }

    public function findByExternalId(string $externalCallId): ?UisCallLog
    {
        $call = $this->repository()
            ->select()
            ->where('external_call_id', $externalCallId)
            ->fetchOne();

        return $call instanceof UisCallLog ? $call : null;
    }

    public function findByCounterparty(int $counterpartyId, int $limit = 5): array
    {
        /** @var list<UisCallLog> $calls */
        $calls = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('started_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $calls;
    }

    public function findByDeal(int $dealId, int $limit = 5): array
    {
        /** @var list<UisCallLog> $calls */
        $calls = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('started_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $calls;
    }

    public function findLastByCounterparty(int $counterpartyId): ?UisCallLog
    {
        $call = $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->orderBy('started_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $call instanceof UisCallLog ? $call : null;
    }

    public function findLastByDeal(int $dealId): ?UisCallLog
    {
        $call = $this->repository()
            ->select()
            ->where('deal_id', $dealId)
            ->orderBy('started_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $call instanceof UisCallLog ? $call : null;
    }

    public function countByCounterparty(int $counterpartyId): int
    {
        return $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->count();
    }

    /**
     * @param array<array-key, mixed> $filters
     *
     * @return PaginatedResult<UisCallLog>
     */
    public function page(array $filters, PaginationParams $params): PaginatedResult
    {
        $select = $this->repository()->select();

        $direction = $filters['direction'] ?? null;
        if (is_string($direction) && $direction !== '') {
            $select->where('direction', $direction);
        }

        $status = $filters['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $select->where('status', $status);
        }

        $counterpartyId = $filters['counterpartyId'] ?? null;
        if (is_int($counterpartyId) && $counterpartyId > 0) {
            $select->where('counterparty_id', $counterpartyId);
        }

        $dealId = $filters['dealId'] ?? null;
        if (is_int($dealId) && $dealId > 0) {
            $select->where('deal_id', $dealId);
        }

        $from = $filters['from'] ?? null;
        if ($from instanceof DateTimeImmutable) {
            $select->where('started_at', '>=', $from->format('Y-m-d H:i:s'));
        }

        $to = $filters['to'] ?? null;
        if ($to instanceof DateTimeImmutable) {
            $select->where('started_at', '<=', $to->format('Y-m-d H:i:s'));
        }

        /** @var PaginatedResult<UisCallLog> $result */
        $result = $this->paginate($select, ['id' => 'DESC'], $params);

        return $result;
    }

    public function save(UisCallLog $call): void
    {
        $this->persist($call);
    }
}
