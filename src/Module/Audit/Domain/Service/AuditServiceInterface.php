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

namespace App\Module\Audit\Domain\Service;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface AuditServiceInterface
{
    /**
     * @param array<string, mixed> $changes
     */
    public function log(
        string $entityType,
        string $entityId,
        AuditAction $action,
        ?int $userId = null,
        array $changes = [],
    ): void;

    /**
     * @param array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: string, to?: string, sort?: string, order?: string} $filters
     * @return list<AuditLog>
     */
    public function historyList(array $filters = []): array;

    /**
     * Постраничный журнал аудита с теми же фильтрами, что и historyList().
     *
     * `sort` — `createdAt` (по умолчанию) или `user`; `order` — `asc`/`desc`.
     *
     * @param PaginationParams $params
     * @param array{entityType?: string, entityId?: string, userId?: string, action?: string, from?: string, to?: string, sort?: string, order?: string} $filters
     * @return PaginatedResult<AuditLog>
     */
    public function historyPage(PaginationParams $params, array $filters = []): PaginatedResult;

    /**
     * @return list<AuditLog>
     */
    public function history(string $entityType, string $entityId): array;

    public function findById(int $id): ?AuditLog;

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function diff(array $before, array $after): array;
}