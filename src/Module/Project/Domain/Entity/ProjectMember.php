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

namespace App\Module\Project\Domain\Entity;

use App\Module\Project\Domain\Enum\ProjectMemberRole;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'project_members')]
class ProjectMember
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $projectId;

    #[Column(type: 'bigInteger')]
    private int $userId;

    #[Column(type: 'string(16)', defaultValue: ProjectMemberRole::MEMBER->value)]
    private string $role = ProjectMemberRole::MEMBER->value;

    public function __construct(
        int $projectId,
        int $userId,
        string $role = ProjectMemberRole::MEMBER->value,
    ) {
        $this->projectId = $projectId;
        $this->userId = $userId;
        $this->role = ProjectMemberRole::from($role)->value;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProjectId(): int
    {
        return $this->projectId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getRole(): ProjectMemberRole
    {
        return ProjectMemberRole::from($this->role);
    }

    public function getRoleValue(): string
    {
        return $this->role;
    }

    public function changeRole(string $role): void
    {
        $this->role = $role;
    }
}
