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

namespace App\Module\Category\Application\Service;

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryHasChildrenException;
use App\Module\Category\Domain\Exception\CategoryHasTransactionsException;
use App\Module\Category\Domain\Exception\CategoryInvalidMoveException;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Category\Domain\Service\CategoryServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;

final class CategoryService implements CategoryServiceInterface
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function create(string $name, string $type, ?int $parentId = null): Category
    {
        $parent = null;

        if ($parentId !== null) {
            $parent = $this->getCategory($parentId);
        }

        $category = new Category($name, $type, $parent);
        $this->categoryRepository->save($category);

        return $category;
    }

    public function findAll(): array
    {
        return $this->categoryRepository->findAll();
    }

    public function findById(int $id): ?Category
    {
        return $this->categoryRepository->findById($id);
    }

    public function findChildren(int $parentId): array
    {
        return $this->categoryRepository->findChildren($parentId);
    }

    public function findRoot(): array
    {
        return $this->categoryRepository->findRoot();
    }

    public function rename(int $id, string $newName): void
    {
        $category = $this->getCategory($id);
        $category->rename($newName);
        $this->categoryRepository->save($category);
    }

    public function move(int $id, ?int $parentId): void
    {
        if ($id === $parentId) {
            throw CategoryInvalidMoveException::toSelf($id);
        }

        $category = $this->getCategory($id);
        $parent = $parentId === null ? null : $this->getCategory($parentId);

        if ($parentId !== null && $parent !== null && $this->isDescendant($id, $parentId)) {
            throw CategoryInvalidMoveException::toDescendant($id, $parentId);
        }

        $category->moveTo($parent);
        $this->categoryRepository->save($category);
    }

    public function delete(int $id): void
    {
        $category = $this->getCategory($id);

        if ($this->categoryRepository->findChildren($id) !== []) {
            throw CategoryHasChildrenException::forId($id);
        }

        if ($this->transactionRepository->findByCategory($id) !== []) {
            throw CategoryHasTransactionsException::forId($id);
        }

        $this->categoryRepository->delete($category);
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    private function isDescendant(int $ancestorId, int $candidateId): bool
    {
        $queue = $this->categoryRepository->findChildren($ancestorId);

        while ($queue !== []) {
            $current = array_shift($queue);

            if ($current->getId() === $candidateId) {
                return true;
            }

            $children = $this->categoryRepository->findChildren((int) $current->getId());
            $queue = [...$queue, ...$children];
        }

        return false;
    }
}