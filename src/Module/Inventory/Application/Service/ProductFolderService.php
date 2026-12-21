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

namespace App\Module\Inventory\Application\Service;

use App\Module\Inventory\Domain\Entity\ProductFolder;
use App\Module\Inventory\Domain\Repository\ProductFolderRepositoryInterface;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;

final readonly class ProductFolderService
{
    public function __construct(
        private ProductFolderRepositoryInterface $repository,
        private DatabaseInterface $database,
    ) {
    }

    /** @return list<ProductFolder> */
    public function findAll(?int $parentId = null): array
    {
        return $this->repository->findAll($parentId);
    }

    public function findById(int $id): ?ProductFolder
    {
        return $this->repository->findById($id);
    }

    public function create(string $name, ?int $parentId = null, ?string $externalId = null): ProductFolder
    {
        $this->assertParent($parentId);
        $folder = new ProductFolder($name, $parentId, $externalId);
        $this->repository->save($folder);

        return $folder;
    }

    /** @param array<array-key, mixed> $fields */
    public function update(int $id, array $fields): ProductFolder
    {
        $folder = $this->repository->findById($id);
        if ($folder === null) {
            throw new InvalidArgumentException('Folder not found.');
        }
        if (array_key_exists('name', $fields)) {
            $folder->changeName((string) $fields['name']);
        }
        if (array_key_exists('parentId', $fields)) {
            $parentId = $fields['parentId'] === null || $fields['parentId'] === ''
                ? null
                : (int) $fields['parentId'];
            if ($parentId === $id) {
                throw new InvalidArgumentException('Folder cannot be its own parent.');
            }
            $this->assertParent($parentId);
            $folder->changeParentId($parentId);
        }
        if (array_key_exists('externalId', $fields)) {
            $folder->changeExternalId(
                $fields['externalId'] === null ? null : (string) $fields['externalId'],
            );
        }
        $this->repository->save($folder);

        return $folder;
    }

    public function delete(int $id): void
    {
        $folder = $this->repository->findById($id);
        if ($folder === null) {
            throw new InvalidArgumentException('Folder not found.');
        }
        if ($this->repository->hasChildren($id)) {
            throw new InvalidArgumentException('Folder has child folders.');
        }
        $this->database->transaction(function () use ($folder): void {
            $this->repository->delete($folder);
        });
    }

    private function assertParent(?int $parentId): void
    {
        if ($parentId !== null && $this->repository->findById($parentId) === null) {
            throw new InvalidArgumentException('Parent folder not found.');
        }
    }
}
