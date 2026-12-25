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

use App\Module\Project\Domain\Entity\ProjectMember;

interface ProjectMemberRepositoryInterface
{
    /**
     * Участники проекта, стабильный порядок по id.
     *
     * @return list<ProjectMember>
     */
    public function findByProject(int $projectId): array;

    public function findByProjectAndUser(int $projectId, int $userId): ?ProjectMember;

    /**
     * Id проектов, где пользователь — участник (стабильный порядок по id).
     *
     * @return list<int>
     */
    public function findProjectIdsByUser(int $userId): array;

    /**
     * Id проектов, где пользователь — руководитель (manager), стабильный порядок по projectId.
     *
     * @return list<int>
     */
    public function findManagerProjectIdsByUser(int $userId): array;

    public function save(ProjectMember $member): void;

    public function delete(ProjectMember $member): void;
}
