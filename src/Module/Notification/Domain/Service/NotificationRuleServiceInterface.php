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

use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface NotificationRuleServiceInterface
{
    /**
     * @param list<string> $events пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<NotificationRule>
     */
    public function list(
        array $events = [],
        array $channels = [],
        ?bool $isActive = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult;

    /**
     * @throws \App\Module\Notification\Domain\Exception\NotificationRuleNotFoundException 404
     */
    public function get(int $id): NotificationRule;

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<string> $recipients
     */
    public function create(
        string $name,
        string $event,
        string $channel,
        array $conditions = [],
        array $recipients = [],
        ?string $subject = null,
        bool $isActive = true,
    ): NotificationRule;

    /**
     * @param array<array-key, mixed>|null $conditions null — не менять, [] — очистить
     * @param list<string>|null $recipients null — не менять, [] — очистить
     * @param bool $replaceSubject с subject=null очищает шаблон темы
     */
    public function update(
        int $id,
        ?string $name = null,
        ?string $event = null,
        ?string $channel = null,
        ?array $conditions = null,
        ?array $recipients = null,
        ?string $subject = null,
        bool $replaceSubject = false,
        ?bool $isActive = null,
    ): NotificationRule;

    /**
     * @throws \App\Module\Notification\Domain\Exception\NotificationRuleNotFoundException 404
     */
    public function delete(int $id): void;
}
