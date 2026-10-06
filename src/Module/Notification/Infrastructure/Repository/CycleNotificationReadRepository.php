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

namespace App\Module\Notification\Infrastructure\Repository;

use App\Module\Notification\Domain\Entity\NotificationRead;
use App\Module\Notification\Domain\Repository\NotificationReadRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleNotificationReadRepository extends AbstractCycleRepository implements NotificationReadRepositoryInterface
{
    protected function entityClass(): string
    {
        return NotificationRead::class;
    }

    public function findOne(int $notificationId, int $userId): ?NotificationRead
    {
        /** @var NotificationRead|null $read */
        $read = $this->repository()->findOne(['notification_id' => $notificationId, 'user_id' => $userId]);

        return $read;
    }

    public function findMapByUser(int $userId, array $notificationIds): array
    {
        if ($notificationIds === []) {
            return [];
        }

        /** @var list<NotificationRead> $reads */
        $reads = iterator_to_array(
            $this->repository()->select()
                ->where('user_id', $userId)
                ->andWhere('notification_id', 'IN', $notificationIds)
                ->fetchAll(),
            false,
        );

        $map = [];

        foreach ($reads as $read) {
            $map[$read->getNotificationId()] = $read;
        }

        return $map;
    }

    public function findNotificationIdsByUser(int $userId): array
    {
        /** @var list<NotificationRead> $reads */
        $reads = iterator_to_array(
            $this->repository()->select()->where('user_id', $userId)->fetchAll(),
            false,
        );

        return array_map(
            static fn (NotificationRead $read): int => $read->getNotificationId(),
            $reads,
        );
    }

    public function save(NotificationRead $read): void
    {
        $this->persist($read);
    }

    public function markRead(int $notificationId, int $userId): NotificationRead
    {
        $existing = $this->findOne($notificationId, $userId);

        if ($existing !== null) {
            return $existing;
        }

        $read = new NotificationRead($notificationId, $userId);
        $this->persist($read);

        return $read;
    }
}
