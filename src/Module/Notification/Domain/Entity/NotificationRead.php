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

namespace App\Module\Notification\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Per-user отметка прочтения уведомления.
 *
 * До появления этой таблицы у `Notification` был один `read_at` на запись:
 * для broadcast-записей (`userId IS NULL`) прочтение одним пользователем
 * «съедало» уведомление из непрочитанных у всех остальных. Теперь для каждой
 * пары (notification_id, user_id) есть своя строка; уникальный индекс не
 * даёт дублей, ON DELETE CASCADE чистит при удалении уведомления.
 */
#[Entity(table: 'notification_reads')]
class NotificationRead
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $notificationId;

    #[Column(type: 'integer')]
    private int $userId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $readAt;

    public function __construct(int $notificationId, int $userId, ?DateTimeImmutable $readAt = null)
    {
        $this->notificationId = $notificationId;
        $this->userId = $userId;
        $this->readAt = $readAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNotificationId(): int
    {
        return $this->notificationId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getReadAt(): DateTimeImmutable
    {
        return $this->readAt;
    }
}
