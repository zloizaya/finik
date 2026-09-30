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

use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;

final class CycleWarehouseRepository extends AbstractCycleRepository implements WarehouseRepositoryInterface
{
    protected function entityClass(): string
    {
        return Warehouse::class;
    }

    public function findById(int $id): ?Warehouse
    {
        $warehouse = $this->repository()->findByPK($id);

        return $warehouse instanceof Warehouse ? $warehouse : null;
    }

    public function findAll(?string $search = null): array
    {
        $select = $this->criteriaSelect($search);
        $select->orderBy('id', 'ASC');

        /** @var list<Warehouse> $warehouses */
        $warehouses = iterator_to_array($select->fetchAll(), false);

        return $warehouses;
    }

    public function findPage(PaginationParams $params, ?string $search = null): PaginatedResult
    {
        return $this->paginate($this->criteriaSelect($search), ['id' => 'ASC'], $params);
    }

    public function existsName(string $name, ?int $exceptId = null): bool
    {
        /** @var Select<Warehouse> $select */
        $select = $this->repository()->select()->where('name', $name);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(Warehouse $warehouse): void
    {
        $this->persist($warehouse);
    }

    public function delete(Warehouse $warehouse): void
    {
        $this->deleteEntity($warehouse);
    }

    public function deleteAll(): void
    {
        /** @var Warehouse $warehouse */
        foreach ($this->repository()->findAll() as $warehouse) {
            $this->deleteEntity($warehouse);
        }
    }

    /**
     * @return Select<Warehouse>
     */
    private function criteriaSelect(?string $search): Select
    {
        /** @var Select<Warehouse> $select */
        $select = $this->repository()->select();

        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('name', 'ILIKE', '%' . $search . '%')
                        ->orWhere('address', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $select;
    }
}
