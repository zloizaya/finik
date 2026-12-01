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

namespace App\Module\Job\Domain\Repository;

use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface JobRepositoryInterface
{
    /**
     * @param array<array-key, mixed> $payload
     */
    public function enqueue(
        JobType $type,
        array $payload = [],
        int $maxAttempts = 3,
        ?DateTimeImmutable $availableAt = null,
    ): Job;

    public function findById(int $id): ?Job;

    /**
     * @param list<JobType>|null $types null = все типы
     * @param list<JobStatus>|null $statuses null = все статусы
     * @return PaginatedResult<Job>
     */
    public function findPage(
        PaginationParams $params,
        ?array $types = null,
        ?array $statuses = null,
    ): PaginatedResult;

    /**
     * Атомарно резервирует следующую готовую задачу (pending, `available_at` <= now)
     * и переводит её в running. Возвращает null, если очереди нет либо все записи
     * заблокированы другими воркерами.
     *
     * @param list<JobType>|null $types
     */
    public function reserveNext(?array $types, DateTimeImmutable $now): ?Job;

    public function save(Job $job): void;

    /**
     * Удаляет завершённые записи (done/failed) старше указанного момента.
     * Возвращает количество удалённых строк.
     */
    public function deleteFinishedBefore(DateTimeImmutable $moment): int;
}
