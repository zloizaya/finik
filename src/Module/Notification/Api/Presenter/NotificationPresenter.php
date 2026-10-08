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

namespace App\Module\Notification\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Notification\Domain\Entity\Notification;

/**
 * @implements PresenterInterface<Notification>
 */
final readonly class NotificationPresenter implements PresenterInterface
{
    /**
     * @param array<int, string> $readAtMap [notificationId => readAt] из
     *        `NotificationService::readAtMapForUser` — `read`/`readAt` в ответе
     *        вычисляются по состоянию прочтения текущего пользователя.
     */
    public function __construct(
        private array $readAtMap = [],
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Notification) {
            return [];
        }

        $id = $value->getId();
        $readAt = $id !== null ? ($this->readAtMap[$id] ?? null) : null;

        return [
            'id' => $value->getId(),
            'userId' => $value->getUserId(),
            'channel' => $value->getChannel()->value,
            'event' => $value->getEvent(),
            'subject' => $value->getSubject(),
            'body' => $value->getBody(),
            'status' => $value->getStatus()->value,
            'recipient' => $value->getRecipient(),
            'error' => $value->getError(),
            'read' => $readAt !== null,
            'readAt' => $readAt,
            'sentAt' => $value->getSentAt()?->format('Y-m-d H:i:s'),
            'createdAt' => $value->getCreatedAt()->format('Y-m-d H:i:s'),
            'payload' => $value->getPayload(),
        ];
    }
}
