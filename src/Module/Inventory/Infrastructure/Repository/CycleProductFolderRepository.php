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

use App\Module\Inventory\Domain\Entity\ProductFolder;
use App\Module\Inventory\Domain\Repository\ProductFolderRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleProductFolderRepository extends AbstractCycleRepository implements ProductFolderRepositoryInterface
{
    protected function entityClass(): string
    {
        return ProductFolder::class;
    }

    public function findById(int $id): ?ProductFolder
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof ProductFolder ? $entity : null;
    }

    public function findAll(?int $parentId = null): array
    {
        /** @var Select<ProductFolder> $select */
        $select = $this->repository()->select();
        if ($parentId !== null) {
            $select->where('parent_id', $parentId);
        }
        $select->orderBy('id', 'ASC');

        /** @var list<ProductFolder> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function hasChildren(int $id): bool
    {
        /** @var Select<ProductFolder> $select */
        $select = $this->repository()->select()->where('parent_id', $id);

        return $select->count() > 0;
    }

    public function save(ProductFolder $folder): void
    {
        $this->persist($folder);
    }

    public function delete(ProductFolder $folder): void
    {
        $this->deleteEntity($folder);
    }

    public function deleteAll(): void
    {
        foreach ($this->findAll() as $folder) {
            $this->deleteEntity($folder);
        }
    }
}
