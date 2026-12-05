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

namespace App\Module\Bizon365\Infrastructure\Repository;

use App\Module\Bizon365\Domain\Entity\Bizon365Order;
use App\Module\Bizon365\Domain\Repository\Bizon365OrderRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleBizon365OrderRepository extends AbstractCycleRepository implements Bizon365OrderRepositoryInterface
{
    protected function entityClass(): string
    {
        return Bizon365Order::class;
    }

    public function findByExternalOrderId(string $externalOrderId): ?Bizon365Order
    {
        $order = $this->repository()
            ->select()
            ->where('external_order_id', $externalOrderId)
            ->fetchOne();

        return $order instanceof Bizon365Order ? $order : null;
    }

    public function page(
        ?int $counterpartyId,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        PaginationParams $params,
    ): PaginatedResult {
        $select = $this->repository()->select();
        if ($counterpartyId !== null) {
            $select->where('counterparty_id', $counterpartyId);
        }
        if ($from !== null) {
            $select->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $select->where('created_at', '<=', $to);
        }

        /** @var PaginatedResult<Bizon365Order> $result */
        $result = $this->paginate($select, ['created_at' => 'DESC', 'id' => 'DESC'], $params);

        return $result;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Bizon365Order> $orders */
        $orders = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $orders;
    }

    public function findUnmatched(int $limit = 500): array
    {
        /** @var list<Bizon365Order> $orders */
        $orders = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', null)
                ->orderBy('id', 'ASC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $orders;
    }

    public function save(Bizon365Order $order): void
    {
        $this->persist($order);
    }

    public function saveMany(iterable $orders): void
    {
        $this->persistAll($orders);
    }

    public function count(): int
    {
        return $this->repository()->select()->count();
    }

    public function countUnmatched(): int
    {
        return $this->repository()
            ->select()
            ->where('counterparty_id', null)
            ->count();
    }
}
