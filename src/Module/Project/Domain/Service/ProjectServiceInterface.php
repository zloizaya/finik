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

namespace App\Module\Project\Domain\Service;

use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Entity\ProjectMember;
use App\Module\Project\Domain\ValueObject\ProjectPlanVsFact;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface ProjectServiceInterface
{
    public function create(
        string $name,
        ?string $code,
        string $status,
        ?DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        ?int $budgetAmount,
        string $currency,
        ?int $customerId,
        ?int $responsibleUserId,
        ?string $description,
        int $creatorUserId,
    ): Project;

    /**
     * Без soft-deleted (null, если не найден или удалён).
     */
    public function findById(int $id): ?Project;

    /**
     * Проекты по списку id без soft-deleted (для подстановки названий в таблицы).
     *
     * @param list<int> $ids
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return list<Project>
     */
    public function findByIds(array $ids, ?array $allowedIds = null): array;

    /**
     * Постраничный список без soft-deleted.
     *
     * @param string|null $status значение enum ProjectStatus
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<Project>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?array $allowedIds = null,
        ?string $search = null,
    ): PaginatedResult;

    /**
     * Обновление по карте изменений: ключ присутствует — применить
     * (null очищает nullable-поле), ключа нет — не трогать.
     *
     * @param array<string, mixed> $changes
     */
    public function update(int $id, array $changes): Project;

    /**
     * Soft delete (восстановление — restore()).
     */
    public function delete(int $id): void;

    public function restore(int $id): void;

    /**
     * Участники проекта (проект обязан существовать, иначе 404).
     *
     * @return list<ProjectMember>
     */
    public function members(int $projectId): array;

    public function addMember(int $projectId, int $userId, string $role): ProjectMember;

    public function removeMember(int $projectId, int $userId): void;

    /**
     * План-факт проекта за период: план из бюджетов проекта (иначе
     * Project.budgetAmount), факт — доходы/расходы за период.
     */
    public function planVsFact(
        int $projectId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): ProjectPlanVsFact;
}
