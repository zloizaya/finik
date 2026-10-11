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

namespace App\Tests\Unit\Auth\Stub;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

/** Пустой сервис аудита для unit-тестов: журнал не ведётся. */
final class NoopAuditService implements AuditServiceInterface
{
    public function log(
        string $entityType,
        string $entityId,
        AuditAction $action,
        ?int $userId = null,
        array $changes = [],
    ): void {
    }

    /** @return list<AuditLog> */
    public function historyList(array $filters = []): array
    {
        return [];
    }

    /** @return PaginatedResult<AuditLog> */
    public function historyPage(PaginationParams $params, array $filters = []): PaginatedResult
    {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    /** @return list<AuditLog> */
    public function history(string $entityType, string $entityId): array
    {
        return [];
    }

    public function findById(int $id): ?AuditLog
    {
        return null;
    }

    public function diff(array $before, array $after): array
    {
        return [];
    }
}
