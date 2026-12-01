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

namespace App\Module\CrmAutomation\Infrastructure\Repository;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationLog;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationLogRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

final class CycleCrmAutomationLogRepository extends AbstractCycleRepository implements CrmAutomationLogRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationLog::class;
    }

    public function findById(int $id): ?CrmAutomationLog
    {
        /** @var CrmAutomationLog|null $log */
        $log = $this->repository()->select()->where('id', $id)->fetchOne();

        return $log;
    }

    public function findAll(
        ?int $ruleId = null,
        ?string $entity = null,
        ?int $entityId = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult {
        /** @var Select<CrmAutomationLog> $query */
        $query = $this->repository()->select();

        if ($ruleId !== null) {
            $query = $query->where('ruleId', $ruleId);
        }
        if ($entity !== null) {
            $query = $query->where('entity', $entity);
        }
        if ($entityId !== null) {
            $query = $query->where('entityId', $entityId);
        }
        if ($status !== null) {
            $query = $query->where('status', $status);
        }
        if ($from !== null) {
            $query = $query->where('createdAt', '>=', $from);
        }
        if ($to !== null) {
            $query = $query->where('createdAt', '<=', $to);
        }

        return $this->paginate($query, ['id' => 'DESC'], $params);
    }

    public function save(CrmAutomationLog $log): void
    {
        $this->persist($log);
    }
}
