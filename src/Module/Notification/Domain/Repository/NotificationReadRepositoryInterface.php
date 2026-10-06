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

namespace App\Module\Notification\Domain\Repository;

use App\Module\Notification\Domain\Entity\NotificationRead;

interface NotificationReadRepositoryInterface
{
    /**
     * Отметка о прочтении конкретного уведомления конкретным пользователем.
     */
    public function findOne(int $notificationId, int $userId): ?NotificationRead;

    /**
     * Все отметки чтения пользователя по списку id уведомлений (для выдачи
     * `read`/`readAt` в presenter): один запрос IN-ом.
     *
     * @param list<int> $notificationIds
     * @return array<int, NotificationRead> notificationId => отметка
     */
    public function findMapByUser(int $userId, array $notificationIds): array;

    /**
     * id уведомлений, прочитанных пользователем хоть раз — база для фильтра
     * «непрочитанное» (NOT IN от inbox-запроса).
     *
     * @return list<int>
     */
    public function findNotificationIdsByUser(int $userId): array;

    public function save(NotificationRead $read): void;

    /** Идемпотентно: нет записи — создаём, иначе возвращаем оригинал. */
    public function markRead(int $notificationId, int $userId): NotificationRead;
}
