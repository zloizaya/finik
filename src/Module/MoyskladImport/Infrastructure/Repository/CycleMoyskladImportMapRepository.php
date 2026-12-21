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

namespace App\Module\MoyskladImport\Infrastructure\Repository;

use App\Module\MoyskladImport\Domain\Entity\MoyskladImportMap;
use Cycle\ORM\Select;
use App\Module\MoyskladImport\Domain\Repository\MoyskladImportMapRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleMoyskladImportMapRepository extends AbstractCycleRepository implements MoyskladImportMapRepositoryInterface
{
    protected function entityClass(): string
    {
        return MoyskladImportMap::class;
    }

    public function findById(int $id): ?MoyskladImportMap
    {
        $map = $this->repository()->findByPK($id);

        return $map instanceof MoyskladImportMap ? $map : null;
    }

    public function findByMoyskladId(string $entityType, string $moyskladId): ?MoyskladImportMap
    {
        $map = $this->repository()->findOne([
            'entity_type' => $entityType,
            'moysklad_id' => $moyskladId,
        ]);

        return $map instanceof MoyskladImportMap ? $map : null;
    }

    /**
     * @return list<MoyskladImportMap>
     */
    public function findAll(): array
    {
        /** @var Select<MoyskladImportMap> $select */
        $select = $this->repository()->select();
        $select->orderBy('id', 'ASC');
        /** @var list<MoyskladImportMap> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(MoyskladImportMap $map): void
    {
        $this->persist($map);
    }

    public function delete(MoyskladImportMap $map): void
    {
        $this->deleteEntity($map);
    }
}
