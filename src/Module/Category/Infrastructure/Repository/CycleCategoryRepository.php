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

namespace App\Module\Category\Infrastructure\Repository;

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleCategoryRepository extends AbstractCycleRepository implements CategoryRepositoryInterface
{
    protected function entityClass(): string
    {
        return Category::class;
    }

    public function findById(int $id): ?Category
    {
        $category = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $category instanceof Category ? $category : null;
    }

    public function findAll(bool $includeDeleted = false): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        /** @var list<Category> $categories */
        $categories = iterator_to_array($select, false);

        return $categories;
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        bool $includeDeleted = false,
    ): PaginatedResult {
        /** @var Select<Category> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        if ($type !== null) {
            $select->where('type', $type);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findChildren(int $parentId): array
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array(
            $this->repository()
                ->select()
                ->where('parent_id', $parentId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $categories;
    }

    public function findRoot(): array
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array(
            $this->repository()
                ->select()
                ->where('parent_id', null)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $categories;
    }

    public function findByNameAndType(string $name, string $type): ?Category
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array(
            $this->repository()
                ->select()
                ->where('name', $name)
                ->andWhere('type', $type)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $categories[0] ?? null;
    }

    public function findWithDeleted(int $id): ?Category
    {
        $category = $this->repository()->findByPK($id);

        return $category instanceof Category ? $category : null;
    }

    public function save(Category $category): void
    {
        $this->persist($category);
    }

    public function delete(Category $category): void
    {
        $category->markDeleted();
        $this->persist($category);
    }

    public function restore(Category $category): void
    {
        $category->restore();
        $this->persist($category);
    }
}