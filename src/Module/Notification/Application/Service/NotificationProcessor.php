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

namespace App\Module\Notification\Application\Service;

use App\Module\Notification\Domain\Repository\NotificationRepositoryInterface;
use App\Module\Notification\Domain\Service\NotificationChannelInterface;
use App\Module\Notification\Domain\Service\NotificationProcessorInterface;
use App\Module\Notification\Domain\ValueObject\ProcessResult;
use Throwable;

/**
 * Доставка очереди `pending`-уведомлений (команда `notification:process`).
 *
 * Канал ищется по коду; неизвестный код и любая ошибка доставки переводят
 * уведомление в `failed` с текстом ошибки (доступен retry через API).
 */
final class NotificationProcessor implements NotificationProcessorInterface
{
    /**
     * @param list<NotificationChannelInterface> $channels
     */
    public function __construct(
        private readonly NotificationRepositoryInterface $notifications,
        private readonly array $channels,
    ) {
    }

    public function process(int $limit = 100): ProcessResult
    {
        $processed = 0;
        $sent = 0;
        $failed = 0;

        foreach ($this->notifications->findPending($limit) as $notification) {
            $processed++;
            $channel = $this->channel($notification->getChannel()->value);

            if ($channel === null) {
                $notification->markFailed("No channel registered for {$notification->getChannel()->value}.");
                $this->notifications->save($notification);
                $failed++;
                continue;
            }

            try {
                $channel->send($notification);
                $this->notifications->save($notification);
                $sent++;
            } catch (Throwable $exception) {
                $notification->markFailed($exception->getMessage());
                $this->notifications->save($notification);
                $failed++;
            }
        }

        return new ProcessResult($processed, $sent, $failed);
    }

    private function channel(string $code): ?NotificationChannelInterface
    {
        foreach ($this->channels as $channel) {
            if ($channel->getCode() === $code) {
                return $channel;
            }
        }

        return null;
    }
}
