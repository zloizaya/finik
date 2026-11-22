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

namespace App\Module\LegalEntity\Infrastructure\Repository;

use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

final class CycleLegalEntityRepository extends AbstractCycleRepository implements LegalEntityRepositoryInterface
{
    protected function entityClass(): string
    {
        return LegalEntity::class;
    }

    public function findById(int $id): ?LegalEntity
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof LegalEntity ? $entity : null;
    }

    public function findByName(string $name): ?LegalEntity
    {
        $entity = $this->repository()
            ->select()
            ->where('name', $name)
            ->fetchOne();

        return $entity instanceof LegalEntity ? $entity : null;
    }

    public function findByInn(string $inn): ?LegalEntity
    {
        $entity = $this->repository()
            ->select()
            ->where('inn', $inn)
            ->fetchOne();

        return $entity instanceof LegalEntity ? $entity : null;
    }

    public function findAll(): array
    {
        /** @var list<LegalEntity> $entities */
        $entities = iterator_to_array(
            $this->repository()->select()->orderBy('id', 'ASC')->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<LegalEntity> $entities */
        $entities = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'IN', $ids)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entities;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?array $allowedIds = null,
        ?string $search = null,
    ): PaginatedResult {
        if ($allowedIds !== null && $allowedIds === []) {
            /** @var PaginatedResult<LegalEntity> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<LegalEntity> $select */
        $select = $this->repository()->select();

        if ($status === 'active') {
            $select->andWhere('is_active', true);
        } elseif ($status === 'inactive') {
            $select->andWhere('is_active', false);
        }
        if ($allowedIds !== null) {
            $select->andWhere('id', 'IN', $allowedIds);
        }
        if ($search !== null && $search !== '') {
            $select->andWhere(
                static function (QueryBuilder $q) use ($search): void {
                    $q->where('name', 'ILIKE', '%' . $search . '%')
                        ->orWhere('inn', 'ILIKE', '%' . $search . '%');
                },
            );
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function save(LegalEntity $legalEntity): void
    {
        $this->persist($legalEntity);
    }

    public function delete(LegalEntity $legalEntity): void
    {
        $this->deleteEntity($legalEntity);
    }
}
