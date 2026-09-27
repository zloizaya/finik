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

use App\Module\Notification\Application\Service\NotificationEventListener;
use App\Shared\Event\BusinessEvent;

return [
    // Слушатель уведомлений на все бизнес-события (единый класс BusinessEvent
    // вместо отдельных событий — модули-эмиттеры не зависят от Notification).
    // Группа `events` попадает и в web-, и в console-конфигурацию
    // (см. config/configuration.php: 'events-web' => '$events').
    BusinessEvent::class => [
        NotificationEventListener::class,
    ],
];
