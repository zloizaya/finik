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

namespace App\Module\Job\Domain\Service;

use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Exception\JobNotFoundException;
use App\Module\Job\Domain\ValueObject\QueueProcessResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface JobServiceInterface
{
    /**
     * Поставить задачу в очередь (async-режим API, cron-расписания).
     *
     * @param array<array-key, mixed> $payload
     */
    public function enqueue(
        JobType $type,
        array $payload = [],
        int $maxAttempts = 3,
        ?DateTimeImmutable $availableAt = null,
    ): Job;

    /**
     * @throws JobNotFoundException
     */
    public function get(int $id): Job;

    /**
     * @param list<JobType>|null $types null = все типы
     * @param list<JobStatus>|null $statuses null = все статусы
     * @return PaginatedResult<Job>
     */
    public function findPage(PaginationParams $params, ?array $types = null, ?array $statuses = null): PaginatedResult;

    /**
     * Выполнить конкретную задачу немедленно, без ожидания очереди
     * (`queue:run <id>`). Задача должна быть в статусе pending.
     *
     * @throws JobNotFoundException
     */
    public function run(int $id): Job;

    /**
     * Основной цикл воркера: резервирует и выполняет готовые задачи, пока
     * `$limit` не исчерпан либо очередь не пуста.
     *
     * @param list<JobType>|null $types null = все типы
     */
    public function process(?array $types, int $limit): QueueProcessResult;

    /**
     * Удалить завершённые записи старше указанного момента (housekeeping).
     */
    public function purge(DateTimeImmutable $before): int;
}
