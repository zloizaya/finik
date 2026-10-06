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

use App\Module\Notification\Domain\Entity\Notification;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface NotificationRepositoryInterface
{
    public function findById(int $id): ?Notification;

    /**
     * Inbox пользователя: `user_id = $userId` либо broadcast (`user_id IS NULL`).
     *
     * @param list<string> $statuses пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<Notification>
     */
    public function findForUser(
        int $userId,
        array $statuses = [],
        array $channels = [],
        ?bool $unreadOnly = null,
        ?string $event = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult;

    /**
     * Очередь доставки: pending-уведомления в порядке id ASC.
     *
     * @return list<Notification>
     */
    public function findPending(int $limit): array;

    /**
     * Последнее уведомление с тем же ключом подавления не старше $since —
     * используется для троттлинга повторяющихся событий.
     */
    public function findByDedupeKeySince(string $dedupeKey, DateTimeImmutable $since): ?Notification;

    public function countUnread(int $userId): int;

    /**
     * Inbox-записи канала in_app, ещё не отмеченные пользователем как
     * прочитанные (собственные + broadcast). Основа для
     * `NotificationService::markAllRead()`.
     *
     * @return list<Notification>
     */
    public function findInboxUnreadForUser(int $userId, int $limit = 10000): array;

    public function save(Notification $notification): void;

    public function delete(Notification $notification): void;
}
