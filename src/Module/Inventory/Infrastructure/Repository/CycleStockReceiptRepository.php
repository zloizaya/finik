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

namespace App\Module\Inventory\Infrastructure\Repository;

use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Module\Inventory\Domain\Repository\StockReceiptRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

use function iterator_to_array;
use function strtolower;

final class CycleStockReceiptRepository extends AbstractCycleRepository implements StockReceiptRepositoryInterface
{
    protected function entityClass(): string
    {
        return StockReceipt::class;
    }

    public function findById(int $id): ?StockReceipt
    {
        $receipt = $this->repository()->findByPK($id);

        return $receipt instanceof StockReceipt ? $receipt : null;
    }

    public function findByNumber(string $number): ?StockReceipt
    {
        $receipt = $this->repository()->select()->where('number', $number)->fetchOne();

        return $receipt instanceof StockReceipt ? $receipt : null;
    }

    public function lockById(int $id): ?StockReceipt
    {
        /** @var Select<StockReceipt> $select */
        $select = $this->repository()->select()->where('id', $id)->forUpdate();
        $receipt = $select->fetchOne();

        return $receipt instanceof StockReceipt ? $receipt : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($status, $warehouseId, $dateFrom, $dateTo, $q),
            $this->orderColumns($sort, $order),
            $params,
        );
    }

    public function findAll(
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): array {
        $select = $this->criteriaSelect($status, $warehouseId, $dateFrom, $dateTo, $q);
        foreach ($this->orderColumns($sort, $order) as $column => $direction) {
            $select->orderBy($column, $direction);
        }

        /** @var list<StockReceipt> $receipts */
        $receipts = iterator_to_array($select->fetchAll(), false);

        return $receipts;
    }

    public function existsNumber(string $number, ?int $excludeId = null): bool
    {
        /** @var Select<StockReceipt> $select */
        $select = $this->repository()->select()->where('number', $number);
        if ($excludeId !== null) {
            $select->andWhere('id', '!=', $excludeId);
        }

        return $select->count() > 0;
    }

    public function save(StockReceipt $receipt): void
    {
        $this->persist($receipt);
    }

    public function delete(StockReceipt $receipt): void
    {
        $this->deleteEntity($receipt);
    }

    public function deleteAll(): void
    {
        /** @var StockReceipt $receipt */
        foreach ($this->repository()->select()->orderBy('id', 'ASC')->fetchAll() as $receipt) {
            $this->deleteEntity($receipt);
        }
    }

    /**
     * @return array<non-empty-string, 'ASC'|'DESC'>
     */
    private function orderColumns(?string $sort, ?string $order): array
    {
        $sortMap = [
            'date' => 'date',
            'number' => 'number',
            'status' => 'status',
            'id' => 'id',
        ];
        if ($sort === null || !isset($sortMap[$sort])) {
            return ['id' => 'ASC'];
        }
        $dir = strtolower((string) $order) === 'asc' ? 'ASC' : 'DESC';
        $ordered = [$sortMap[$sort] => $dir];
        if ($sortMap[$sort] !== 'id') {
            $ordered['id'] = $dir;
        }

        /** @var array<non-empty-string, 'ASC'|'DESC'> $ordered */
        return $ordered;
    }

    /**
     * @return Select<StockReceipt>
     */
    private function criteriaSelect(
        ?string $status,
        ?int $warehouseId,
        ?DateTimeImmutable $dateFrom,
        ?DateTimeImmutable $dateTo,
        ?string $q,
    ): Select {
        /** @var Select<StockReceipt> $select */
        $select = $this->repository()->select();

        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($warehouseId !== null) {
            $select->andWhere('warehouse_id', $warehouseId);
        }
        if ($dateFrom !== null) {
            $select->andWhere('date', '>=', $dateFrom);
        }
        if ($dateTo !== null) {
            $select->andWhere('date', '<=', $dateTo);
        }
        if ($q !== null && $q !== '') {
            $select->andWhere(
                static function (QueryBuilder $query) use ($q): void {
                    $query->where('number', 'ILIKE', '%' . $q . '%')
                        ->orWhere('comment', 'ILIKE', '%' . $q . '%');
                },
            );
        }

        return $select;
    }
}
