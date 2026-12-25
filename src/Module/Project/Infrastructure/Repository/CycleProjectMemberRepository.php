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

namespace App\Module\Project\Infrastructure\Repository;

use App\Module\Project\Domain\Entity\ProjectMember;
use App\Module\Project\Domain\Enum\ProjectMemberRole;
use App\Module\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleProjectMemberRepository extends AbstractCycleRepository implements ProjectMemberRepositoryInterface
{
    protected function entityClass(): string
    {
        return ProjectMember::class;
    }

    public function findByProject(int $projectId): array
    {
        /** @var list<ProjectMember> $members */
        $members = iterator_to_array(
            $this->repository()
                ->findAll(['projectId' => $projectId], ['id' => 'ASC']),
            false,
        );

        return $members;
    }

    public function findByProjectAndUser(int $projectId, int $userId): ?ProjectMember
    {
        $member = $this->repository()
            ->findOne(['projectId' => $projectId, 'userId' => $userId]);

        return $member instanceof ProjectMember ? $member : null;
    }

    public function findProjectIdsByUser(int $userId): array
    {
        /** @var list<ProjectMember> $members */
        $members = iterator_to_array(
            $this->repository()
                ->findAll(['userId' => $userId], ['projectId' => 'ASC']),
            false,
        );

        $ids = [];
        foreach ($members as $member) {
            $ids[] = $member->getProjectId();
        }

        return array_values(array_unique($ids));
    }

    public function findManagerProjectIdsByUser(int $userId): array
    {
        /** @var list<ProjectMember> $members */
        $members = iterator_to_array(
            $this->repository()
                ->findAll(
                    ['userId' => $userId, 'role' => ProjectMemberRole::MANAGER->value],
                    ['projectId' => 'ASC'],
                ),
            false,
        );

        $ids = [];
        foreach ($members as $member) {
            $ids[] = $member->getProjectId();
        }

        return array_values(array_unique($ids));
    }

    public function save(ProjectMember $member): void
    {
        $this->persist($member);
    }

    public function delete(ProjectMember $member): void
    {
        $this->deleteEntity($member);
    }
}
