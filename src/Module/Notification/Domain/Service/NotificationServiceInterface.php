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

namespace App\Module\Notification\Domain\Service;

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\ValueObject\DispatchResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\BusinessEvent;

/**
 * Создание уведомлений (в т.ч. по бизнес-событию) и in-app inbox.
 * Доставку по внешним каналам выполняет {@see NotificationProcessorInterface}.
 */
interface NotificationServiceInterface
{
    /**
     * Создаёт уведомление (статус `pending`; `in_app` обрабатывается сразу).
     */
    public function create(
        string $subject,
        string $body,
        ?int $userId = null,
        ?string $channel = null,
        ?string $event = null,
        ?string $recipient = null,
        ?string $dedupeKey = null,
        ?array $payload = null,
    ): Notification;

    /**
     * Применяет правила к бизнес-событию и создаёт уведомления.
     */
    public function dispatchEvent(BusinessEvent $event): DispatchResult;

    /**
     * Inbox пользователя (собственные записи + broadcast) с фильтрами и пагинацией.
     *
     * @param list<string> $statuses пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<Notification>
     */
    public function listForUser(
        int $userId,
        array $statuses = [],
        array $channels = [],
        ?bool $unreadOnly = null,
        ?string $event = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult;

    /**
     * Уведомление пользователя; broadcast (user_id = null) доступен всем.
     *
     * @throws \App\Module\Notification\Domain\Exception\NotificationNotFoundException 404
     * @throws \App\Module\Notification\Domain\Exception\NotificationForbiddenException 404
     */
    public function view(int $id, int $userId): Notification;

    /**
     * @throws \App\Module\Notification\Domain\Exception\NotificationNotFoundException 404
     * @throws \App\Module\Notification\Domain\Exception\NotificationForbiddenException 404
     */
    public function markRead(int $id, int $userId): Notification;

    public function markAllRead(int $userId): int;

    public function unreadCount(int $userId): int;

    /**
     * Карта notificationId => readAt (`Y-m-d H:i:s`) для presenter.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function readAtMapForUser(int $userId, array $ids): array;

    /**
     * Возвращает failed-уведомление в очередь доставки.
     *
     * @throws \App\Module\Notification\Domain\Exception\NotificationNotFoundException 404
     * @throws \App\Module\Notification\Domain\Exception\NotificationForbiddenException 404
     * @throws \App\Module\Notification\Domain\Exception\NotificationInvalidRetryException 422
     */
    public function retry(int $id, int $userId): Notification;

    /**
     * @throws \App\Module\Notification\Domain\Exception\NotificationNotFoundException 404
     * @throws \App\Module\Notification\Domain\Exception\NotificationForbiddenException 404
     */
    public function delete(int $id, int $userId): Notification;
}
