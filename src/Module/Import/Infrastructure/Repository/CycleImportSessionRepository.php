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

namespace App\Module\Import\Infrastructure\Repository;

use App\Module\Import\Domain\Entity\ImportSession;
use App\Module\Import\Domain\Repository\ImportSessionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

final class CycleImportSessionRepository extends AbstractCycleRepository implements ImportSessionRepositoryInterface
{
    protected function entityClass(): string
    {
        return ImportSession::class;
    }

    public function findById(int $id): ?ImportSession
    {
        $session = $this->repository()->findByPK($id);

        return $session instanceof ImportSession ? $session : null;
    }

    public function findPage(PaginationParams $params): PaginatedResult
    {
        /** @var Select<ImportSession> $select */
        $select = $this->repository()->select();

        return $this->paginate($select, ['created_at' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function findOlderThan(DateTimeImmutable $cutoff): array
    {
        /** @var Select<ImportSession> $select */
        $select = $this->repository()->select();
        $select->where('created_at', '<', $cutoff);
        $select->orderBy('created_at', 'ASC');

        /** @var list<ImportSession> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(ImportSession $session): void
    {
        $this->persist($session);
    }

    public function delete(ImportSession $session): void
    {
        $this->deleteEntity($session);
    }
}
