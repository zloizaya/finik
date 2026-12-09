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

namespace App\Module\Audit\Application\Service;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Repository\AuditRepositoryInterface;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;

use function array_key_exists;

final class AuditService implements AuditServiceInterface
{
    public function __construct(
        private readonly AuditRepositoryInterface $auditRepository,
        private readonly CurrentUserIdHolder $currentUserIdHolder,
    ) {
    }

    public function log(
        string $entityType,
        string $entityId,
        AuditAction $action,
        ?int $userId = null,
        array $changes = [],
    ): void {
        $userId ??= $this->currentUserIdHolder->get();

        $this->auditRepository->save(
            new AuditLog(
                $entityType,
                $entityId,
                $action->value,
                $userId === null ? null : (string) $userId,
                $changes,
            ),
        );
    }

    public function historyList(array $filters = []): array
    {
        return $this->auditRepository->findList($this->toCriteria($filters));
    }

    public function historyPage(PaginationParams $params, array $filters = []): PaginatedResult
    {
        return $this->auditRepository->findPage($params, $this->toCriteria($filters));
    }

    /**
     * @param array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: string, to?: string, sort?: string, order?: string} $filters
     * @return array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: DateTimeImmutable, to?: DateTimeImmutable, sort?: string, order?: string}
     */
    private function toCriteria(array $filters): array
    {
        $criteria = [];

        if (array_key_exists('entityType', $filters) && $filters['entityType'] !== '') {
            $criteria['entityType'] = $filters['entityType'];
        }
        if (array_key_exists('entityId', $filters) && $filters['entityId'] !== '') {
            $criteria['entityId'] = $filters['entityId'];
        }
        if (array_key_exists('userId', $filters) && $filters['userId'] !== '') {
            $criteria['userId'] = $filters['userId'];
        }
        if (array_key_exists('action', $filters) && $filters['action'] !== '') {
            $criteria['action'] = $filters['action'];
        }
        if (array_key_exists('from', $filters) && $filters['from'] !== '') {
            $criteria['from'] = new DateTimeImmutable($filters['from']);
        }
        if (array_key_exists('to', $filters) && $filters['to'] !== '') {
            $criteria['to'] = new DateTimeImmutable($filters['to']);
        }
        if (array_key_exists('sort', $filters) && $filters['sort'] !== '') {
            $criteria['sort'] = $filters['sort'];
        }
        if (array_key_exists('order', $filters) && $filters['order'] !== '') {
            $criteria['order'] = $filters['order'];
        }

        return $criteria;
    }

    public function history(string $entityType, string $entityId): array
    {
        return $this->auditRepository->findByEntity($entityType, $entityId);
    }

    public function findById(int $id): ?AuditLog
    {
        return $this->auditRepository->findById($id);
    }

    public function diff(array $before, array $after): array
    {
        $diff = [];

        foreach ($before as $field => $oldValue) {
            if (!array_key_exists($field, $after)) {
                continue;
            }

            $newValue = $after[$field];

            if ($newValue !== $oldValue) {
                $diff[$field] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        return $diff;
    }
}