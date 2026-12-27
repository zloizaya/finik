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

use App\Module\Auth\Domain\Entity\User;

interface AuthServiceInterface
{
    /**
     * @return string Сгенерированный токен.
     */
    public function login(string $email, string $password): string;

    public function logout(string $token): void;

    /**
     * TTL API-токена в днях из `API_TOKEN_TTL_DAYS` (0 — бессрочный).
     * Используется для Max-Age auth-cookie.
     */
    public function tokenTtlDays(): int;

    /**
     * Пользователь по валидному (не просроченному) токену.
     */
    public function authenticate(string $token): ?User;

    /**
     * Отзывает все сессии пользователя (удаляет все API-токены).
     * Вызывается при смене пароля.
     */
    public function revokeTokensForUser(int $userId): void;

    /**
     * Меняет пароль пользователя после проверки текущего и отзывает все сессии.
     *
     * @throws \App\Module\Auth\Domain\Exception\UserNotFoundException
     * @throws \App\Module\Auth\Domain\Exception\InvalidCurrentPasswordException
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): void;

    public function createUser(string $email, string $password): User;

    public function findUserById(int $userId): ?User;

    /**
     * Все пользователи, отсортированные по ФИО (при пустых полях — по email).
     *
     * @return list<User>
     */
    public function listUsers(): array;

    /**
     * Обновляет данные профиля пользователя.
     *
     * @param array<string, string|null> $profileChanges Профиль: только переданные ключи
     *        (`firstName`, `lastName`, `middleName`, `phone`); `null` в значении — очистить
     *        поле. Отсутствующий ключ — оставить текущее значение.
     * @param string|null $email Новый email (`null` — не менять).
     *
     * @throws \App\Module\Auth\Domain\Exception\UserNotFoundException
     * @throws \App\Module\Auth\Domain\Exception\UserAlreadyExistsException
     */
    public function updateProfile(
        int $userId,
        array $profileChanges = [],
        ?string $email = null,
    ): User;
}