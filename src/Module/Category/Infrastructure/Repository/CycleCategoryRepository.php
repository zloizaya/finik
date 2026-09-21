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
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleCategoryRepository extends AbstractCycleRepository implements CategoryRepositoryInterface
{
    protected function entityClass(): string
    {
        return Category::class;
    }

    public function findById(int $id): ?Category
    {
        $category = $this->repository()->findByPK($id);

        return $category instanceof Category ? $category : null;
    }

    public function findAll(): array
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array($this->repository()->findAll([], ['id' => 'ASC']), false);

        return $categories;
    }

    public function findChildren(int $parentId): array
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array(
            $this->repository()->findAll(['parent_id' => $parentId], ['id' => 'ASC']),
            false,
        );

        return $categories;
    }

    public function findRoot(): array
    {
        /** @var list<Category> $categories */
        $categories = iterator_to_array(
            $this->repository()->findAll(['parent_id' => null], ['id' => 'ASC']),
            false,
        );

        return $categories;
    }

    public function findByNameAndType(string $name, string $type): ?Category
    {
        $category = $this->repository()
            ->select()
            ->where('name', $name)
            ->andWhere('type', $type)
            ->fetchOne();

        return $category instanceof Category ? $category : null;
    }

    public function save(Category $category): void
    {
        $this->persist($category);
    }

    public function delete(Category $category): void
    {
        $this->deleteEntity($category);
    }
}