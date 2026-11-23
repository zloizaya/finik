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

namespace App\Module\Rbac\Domain\Service;

/**
 * Управление ролями, правами и назначениями RBAC.
 */
interface RbacServiceInterface
{
    /**
     * Синхронизирует права с маршрутами и создаёт роли по умолчанию.
     *
     * @return int Количество созданных прав и назначений.
     */
    public function sync(): int;

    /**
     * Список ролей с описанием, правами, объектными ограничениями, количеством назначений и признаком системной роли.
     *
     * @return list<array{
     *     name: string,
     *     description: string,
     *     permissions: list<string>,
     *     walletIds: list<int>,
     *     budgetIds: list<int>,
     *     userCount: int,
     *     system: bool
     * }>
     */
    public function getRoles(): array;

    /**
     * Роль с правами, объектными ограничениями, количеством назначений и признаком системной роли.
     *
     * @return array{
     *     name: string,
     *     description: string,
     *     permissions: list<string>,
     *     walletIds: list<int>,
     *     budgetIds: list<int>,
     *     userCount: int,
     *     system: bool
     * }|null
     */
    public function getRole(string $name): array|null;

    /**
     * Все права из хранилища, включая служебные права без маршрута
     * (например, `task/view-all`).
     *
     * @return list<string>
     */
    public function getPermissionNames(): array;

    /**
     * Права, назначенные пользователю (с учётом иерархии ролей).
     *
     * @return list<string>
     */
    public function getPermissionsByUser(string $userId): array;

    /**
     * Создать роль и назначить ей права и объектные ограничения.
     *
     * @param list<string> $permissions
     * @param list<int> $walletIds
     * @param list<int> $budgetIds
     *
     * @return array{
     *     name: string,
     *     description: string,
     *     permissions: list<string>,
     *     walletIds: list<int>,
     *     budgetIds: list<int>,
     *     userCount: int,
     *     system: bool
     * }
     */
    public function createRole(
        string $name,
        string $description,
        array $permissions,
        array $walletIds = [],
        array $budgetIds = [],
    ): array;

    /**
     * Обновить описание, права и/или объектные ограничения роли.
     *
     * @param list<string>|null $permissions
     * @param list<int>|null $walletIds
     * @param list<int>|null $budgetIds
     *
     * @return array{
     *     name: string,
     *     description: string,
     *     permissions: list<string>,
     *     walletIds: list<int>,
     *     budgetIds: list<int>,
     *     userCount: int,
     *     system: bool
     * }
     */
    public function updateRole(
        string $name,
        string|null $description,
        array|null $permissions,
        array|null $walletIds = null,
        array|null $budgetIds = null,
    ): array;

    /**
     * Удалить роль. Запрещено, если роль системная или назначена хотя бы одному пользователю.
     */
    public function deleteRole(string $name): void;

    /**
     * Назначить роль пользователю (единственную: старые роли снимаются).
     */
    public function assignRole(string $roleName, string $userId): void;

    /**
     * Снять роль с пользователя.
     */
    public function revokeRole(string $roleName, string $userId): void;

    /**
     * Роли, назначенные пользователю.
     *
     * @return list<string>
     */
    public function getRolesByUser(string $userId): array;

    /**
     * Имеет ли пользователь право (с учётом иерархии ролей).
     */
    public function userHasPermission(string $userId, string $permissionName): bool;

    /**
     * Есть ли у пользователя хотя бы одна из указанных ролей (точное имя).
     *
     * @param list<string> $roles
     */
    public function userHasAnyRole(string $userId, array $roles): bool;

    /**
     * ID объектов заданного типа, к которым ограничен пользователь своими ролями.
     *
     * Семантика «ограничение сверху»: если хотя бы одна роль пользователя не имеет
     * объектных ограничений данного типа (или это роль admin), возвращается null —
     * полный доступ. Иначе возвращается объединение id из всех ограниченных ролей.
     *
     * @param 'wallet'|'budget'|'project'|'legal-entity' $resourceType
     *
     * @return list<int>|null
     */
    public function getAllowedResourceIds(string $userId, string $resourceType): array|null;
}