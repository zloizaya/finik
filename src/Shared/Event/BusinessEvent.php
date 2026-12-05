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

namespace App\Shared\Event;

/**
 * Доменное бизнес-событие, публикуемое через PSR-14 (`EventDispatcherInterface`).
 *
 * Единый класс вместо отдельных событий на каждый модуль: так модули-эмиттеры
 * (Budget, Invoice, …) не зависят от модуля Notification, а Notification
 * подписывается на все события одним слушателем (см.
 * `config/common/events/notification.php`).
 *
 * Имя события соответствует `NotificationEvent` (например, `budget.threshold`),
 * контекст — плоский массив скаляров для подстановки в текст уведомления,
 * `dedupeSuffix` — идентификатор объекта для подавления дублей
 * (например, `budget:12`).
 */
final class BusinessEvent
{
    public const UIS_CALL_STARTED = 'uis.call_started';
    public const UIS_CALL_ENDED = 'uis.call_ended';
    public const UIS_RECORDING_READY = 'uis.recording_ready';
    public const IMBOX_MESSAGE_RECEIVED = 'imbox.message_received';
    public const IMBOX_SYNCED = 'imbox.synced';

    /**
     * @param array<string, scalar|null> $context
     */
    public function __construct(
        private readonly string $name,
        private readonly array $context = [],
        private readonly string $dedupeSuffix = 'global',
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function getDedupeSuffix(): string
    {
        return $this->dedupeSuffix;
    }

    public function get(string $key, string|int|float|bool|null $default = null): string|int|float|bool|null
    {
        $value = $this->context[$key] ?? $default;

        return is_scalar($value) ? $value : $default;
    }

    public function getString(string $key): ?string
    {
        $value = $this->get($key);

        return $value === null ? null : (string) $value;
    }

    public function getInt(string $key): ?int
    {
        $value = $this->get($key);

        return $value === null ? null : (int) $value;
    }
}
