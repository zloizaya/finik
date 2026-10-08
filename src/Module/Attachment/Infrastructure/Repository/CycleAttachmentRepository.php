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

namespace App\Module\Attachment\Infrastructure\Repository;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleAttachmentRepository extends AbstractCycleRepository implements AttachmentRepositoryInterface
{
    protected function entityClass(): string
    {
        return Attachment::class;
    }

    public function findById(int $id): ?Attachment
    {
        $attachment = $this->repository()
            ->select()
            ->where('id', $id)
            ->fetchOne();

        return $attachment instanceof Attachment ? $attachment : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $entityType = null,
        ?string $entityId = null,
    ): PaginatedResult {
        /** @var Select<Attachment> $select */
        $select = $this->repository()->select();

        if ($entityType !== null) {
            $select->where('entity_type', $entityType);
        }
        if ($entityId !== null) {
            $select->where('entity_id', $entityId);
        }

        return $this->paginate($select, ['created_at' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function save(Attachment $attachment): void
    {
        $this->persist($attachment);
    }

    public function delete(Attachment $attachment): void
    {
        $this->deleteEntity($attachment);
    }

    public function findByEntity(string $entityType, string $entityId): array
    {
        /** @var list<Attachment> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('entity_type', $entityType)
                ->andWhere('entity_id', $entityId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }
}
