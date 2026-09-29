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

use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface NotificationRuleRepositoryInterface
{
    public function findById(int $id): ?NotificationRule;

    /**
     * @param list<string> $events пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<NotificationRule>
     */
    public function findAll(
        array $events = [],
        array $channels = [],
        ?bool $isActive = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult;

    /**
     * Активные правила события в порядке id ASC — для слушателя событий.
     *
     * @return list<NotificationRule>
     */
    public function findActiveByEvent(NotificationEvent $event): array;

    public function save(NotificationRule $rule): void;

    public function delete(NotificationRule $rule): void;
}
