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

namespace App\Module\Audit\Infrastructure\Repository;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Repository\AuditRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

final class CycleAuditRepository extends AbstractCycleRepository implements AuditRepositoryInterface
{
    protected function entityClass(): string
    {
        return AuditLog::class;
    }

    public function findById(int $id): ?AuditLog
    {
        $log = $this->repository()->findByPK($id);

        return $log instanceof AuditLog ? $log : null;
    }

    public function findList(array $criteria = []): array
    {
        $select = $this->baseSelect($criteria);
        foreach ($this->orderBy($criteria) as $column => $direction) {
            $select->orderBy($column, $direction);
        }

        /** @var list<AuditLog> $logs */
        $logs = iterator_to_array($select, false);

        return $logs;
    }

    public function findPage(PaginationParams $params, array $criteria = []): PaginatedResult
    {
        return $this->paginate(
            $this->baseSelect($criteria),
            $this->orderBy($criteria),
            $params,
        );
    }

    public function findByEntity(string $entityType, string $entityId): array
    {
        $select = $this->repository()
            ->select()
            ->where('entity_type', $entityType)
            ->andWhere('entity_id', $entityId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC');

        /** @var list<AuditLog> $logs */
        $logs = iterator_to_array($select, false);

        return $logs;
    }

    /**
     * @param array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: DateTimeImmutable, to?: DateTimeImmutable, sort?: string, order?: string} $criteria
     * @return Select<AuditLog>
     */
    private function baseSelect(array $criteria): Select
    {
        /** @var Select<AuditLog> $select */
        $select = $this->repository()->select();

        if (isset($criteria['entityType'])) {
            $select->where('entity_type', $criteria['entityType']);
        }
        if (isset($criteria['entityId'])) {
            $select->andWhere('entity_id', $criteria['entityId']);
        }
        if (isset($criteria['userId'])) {
            $select->andWhere('user_id', $criteria['userId']);
        }
        if (isset($criteria['action'])) {
            $select->andWhere('action', $criteria['action']);
        }
        if (isset($criteria['from'])) {
            $select->andWhere('created_at', '>=', $criteria['from']);
        }
        if (isset($criteria['to'])) {
            $select->andWhere('created_at', '<=', $criteria['to']);
        }

        return $select;
    }

    /**
     * Порядок строк журнала. `user` сортирует по `user_id`: колонка исторически
     * строковая, а ФИО для отображения добавляет presenter без join-а.
     *
     * @param array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: DateTimeImmutable, to?: DateTimeImmutable, sort?: string, order?: string} $criteria
     * @return array<non-empty-string, 'ASC'|'DESC'>
     */
    private function orderBy(array $criteria): array
    {
        $direction = ($criteria['order'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        if (($criteria['sort'] ?? 'createdAt') === 'user') {
            return [
                'user_id' => $direction,
                'created_at' => 'DESC',
                'id' => 'DESC',
            ];
        }

        return [
            'created_at' => $direction,
            'id' => $direction,
        ];
    }

    public function save(AuditLog $log): void
    {
        $this->persist($log);
    }
}