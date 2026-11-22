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

namespace App\Module\Project\Domain\Repository;

use App\Module\Project\Domain\Entity\Project;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ProjectRepositoryInterface
{
    /**
     * Проект без учёта soft delete (null, если не найден или удалён).
     */
    public function findById(int $id): ?Project;

    /**
     * Проект вместе с soft-deleted (для проверки уникальности имени/кода).
     */
    public function findWithDeleted(int $id): ?Project;

    /**
     * По имени среди ВСЕХ записей, включая soft-deleted (уникальность имени на уровне БД).
     */
    public function findByName(string $name): ?Project;

    /**
     * По коду среди ВСЕХ записей, включая soft-deleted.
     */
    public function findByCode(string $code): ?Project;

    /**
     * Все активные (не удалённые) проекты, стабильный порядок по id.
     *
     * @return list<Project>
     */
    public function findAll(): array;

    /**
     * Только заданные id (без удалённых), стабильный порядок по id.
     *
     * @param list<int> $ids
     * @return list<Project>
     */
    public function findByIds(array $ids): array;

    /**
     * Постраничный список (без удалённых, порядок id DESC).
     *
     * @param string|null $status фильтр по статусу (значение enum)
     * @param list<int>|null $allowedIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<Project>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?array $allowedIds = null,
        ?string $search = null,
    ): PaginatedResult;

    public function save(Project $project): void;

    /**
     * Soft delete.
     */
    public function delete(Project $project): void;
}
