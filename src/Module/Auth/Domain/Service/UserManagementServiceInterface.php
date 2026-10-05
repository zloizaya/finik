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

namespace App\Module\Auth\Domain\Service;

interface UserManagementServiceInterface
{
    /**
     * Все пользователи с профилем и ролями, отсортированные по ФИО.
     *
     * @return list<array{
     *     userId: string,
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     *     roles: list<string>,
     * }>
     */
    public function listUsers(): array;

    /**
     * Пользователь с профилем и ролями.
     *
     * @return array{
     *     userId: string,
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     *     roles: list<string>,
     * }|null
     */
    public function getUser(string $userId): array|null;

    /**
     * Создать пользователя с профилем и опциональной ролью.
     *
     * @param string $email Email — идентификатор пользователя (уникален).
     * @param string|null $role Роль для назначения (`null` — без роли).
     *
     * @return array{
     *     userId: string,
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     *     roles: list<string>,
     * }
     */
    public function createUser(
        string $email,
        string $password,
        string|null $firstName,
        string|null $lastName,
        string|null $middleName,
        string|null $phone,
        string|null $role,
    ): array;

    /**
     * Обновить профиль и/или пароль пользователя, при необходимости заменить роли.
     *
     * @param array<string, string|null> $profileChanges Профиль: только переданные ключи
     *        (`firstName`, `lastName`, `middleName`, `phone`); `null` в значении — очистить
     *        поле. Отсутствующий ключ — оставить текущее значение.
     * @param string|null $email Новый email (`null` — не менять).
     * @param string|null $password Новый пароль (`null` — не менять).
     * @param string|null $role Единственная роль после обновления (`null` — не менять роли).
     *
     * @return array{
     *     userId: string,
     *     email: string,
     *     firstName: string|null,
     *     lastName: string|null,
     *     middleName: string|null,
     *     phone: string|null,
     *     roles: list<string>,
     * }
     */
    public function updateUser(
        string $userId,
        array $profileChanges = [],
        string|null $email = null,
        string|null $password = null,
        string|null $role = null,
    ): array;

    /**
     * Удалить пользователя: снимает все роли и удаляет учётную запись.
     * Токены удаляются каскадно (FK CASCADE). Удаление самого себя запрещено.
     */
    public function deleteUser(string $userId, string $currentUserId): void;
}