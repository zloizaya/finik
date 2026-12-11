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

namespace App\Module\Crm\Domain\Service;

/**
 * Сопоставление пользователей amoCRM с сотрудниками Finik.
 */
interface CrmUserMappingServiceInterface
{
    /**
     * Пользователи amoCRM из сырого архива + сотрудники Finik для выбора.
     *
     * Если архив пуст или amoCRM не подключён, `items` пустой, а `users`
     * всё равно заполнен — UI не должен падать.
     *
     * @return array{
     *     items: list<array{
     *         amoUserId: int,
     *         amoName: string|null,
     *         amoEmail: string|null,
     *         finikUserId: int|null,
     *         finikUserName: string|null,
     *         finikUserEmail: string|null,
     *         updatedAt: string|null
     *     }>,
     *     users: list<array{id: int, email: string, name: string, roles: list<string>}>
     * }
     */
    public function listMappings(): array;

    /**
     * Создаёт/обновляет сопоставление. `null` очищает сотрудника, сохраняя
     * строку явного «не сопоставлен».
     *
     * @return array{
     *     amoUserId: int,
     *     amoName: string|null,
     *     amoEmail: string|null,
     *     finikUserId: int|null,
     *     finikUserName: string|null,
     *     finikUserEmail: string|null,
     *     updatedAt: string|null
     * }
     */
    public function saveMapping(int $amoUserId, ?int $finikUserId): array;

    /**
     * Удаляет строку сопоставления. `false` — строки не было.
     */
    public function deleteMapping(int $amoUserId): bool;
}
