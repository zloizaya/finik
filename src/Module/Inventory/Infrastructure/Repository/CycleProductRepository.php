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

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;
use function in_array;

final class CycleProductRepository extends AbstractCycleRepository implements ProductRepositoryInterface
{
    protected function entityClass(): string
    {
        return Product::class;
    }

    public function findById(int $id): ?Product
    {
        $product = $this->repository()->findByPK($id);

        return $product instanceof Product ? $product : null;
    }

    public function findBySku(string $sku): ?Product
    {
        /** @var Select<Product> $select */
        $select = $this->repository()->select()->where('sku', $sku);

        $product = $select->fetchOne();

        return $product instanceof Product ? $product : null;
    }

    public function findAll(?bool $activeOnly = null, ?string $search = null): array
    {
        $select = $this->criteriaSelect($activeOnly, $search);
        $select->orderBy('id', 'ASC');

        /** @var list<Product> $products */
        $products = iterator_to_array($select->fetchAll(), false);

        return $products;
    }

    public function findPage(
        PaginationParams $params,
        ?bool $activeOnly = null,
        ?string $search = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($activeOnly, $search),
            ['id' => 'ASC'],
            $params,
        );
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var Select<Product> $select */
        $select = $this->repository()->select()->where('id', 'IN', $ids);
        $select->orderBy('id', 'ASC');

        /** @var list<Product> $products */
        $products = iterator_to_array($select->fetchAll(), false);

        return $products;
    }

    public function existsSku(string $sku, ?int $exceptId = null): bool
    {
        /** @var Select<Product> $select */
        $select = $this->repository()->select()->where('sku', $sku);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(Product $product): void
    {
        $this->persist($product);
    }

    public function delete(Product $product): void
    {
        $this->deleteEntity($product);
    }

    public function deleteAll(): void
    {
        /** @var Product $product */
        foreach ($this->repository()->findAll() as $product) {
            $this->deleteEntity($product);
        }
    }

    /**
     * @return Select<Product>
     */
    private function criteriaSelect(?bool $activeOnly, ?string $search): Select
    {
        /** @var Select<Product> $select */
        $select = $this->repository()->select();

        if ($activeOnly !== null) {
            $select->andWhere('is_active', $activeOnly);
        }

        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('sku', 'ILIKE', '%' . $search . '%')
                        ->orWhere('name', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $select;
    }
}
