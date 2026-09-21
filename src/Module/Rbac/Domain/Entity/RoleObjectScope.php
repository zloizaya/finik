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

namespace App\Module\Rbac\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Разрешение роли на конкретный объект (кошелёк/бюджет).
 *
 * Семантика «ограничение сверху»: если у роли есть записи данного типа —
 * роль имеет доступ только к перечисленным объектам; если записей нет — роль
 * имеет полный доступ (как сейчас). Роль admin всегда имеет полный доступ.
 */
#[Entity(table: 'rbac_role_object_scope')]
class RoleObjectScope
{
    public const RESOURCE_TYPE_WALLET = 'wallet';
    public const RESOURCE_TYPE_BUDGET = 'budget';

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(126)')]
    private string $role;

    #[Column(type: 'string(20)')]
    private string $resourceType;

    #[Column(type: 'integer')]
    private int $resourceId;

    public function __construct(string $role, string $resourceType, int $resourceId)
    {
        $this->role = $role;
        $this->resourceType = $resourceType;
        $this->resourceId = $resourceId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getResourceType(): string
    {
        return $this->resourceType;
    }

    public function getResourceId(): int
    {
        return $this->resourceId;
    }
}