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

use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Repository\NotificationRuleRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleNotificationRuleRepository extends AbstractCycleRepository implements NotificationRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return NotificationRule::class;
    }

    public function findById(int $id): ?NotificationRule
    {
        /** @var NotificationRule|null $rule */
        $rule = $this->repository()->findOne(['id' => $id]);

        return $rule;
    }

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
    ): PaginatedResult {
        /** @var Select<NotificationRule> $query */
        $query = $this->repository()->select();

        if ($events !== []) {
            $query = $query->where('event', 'IN', $events);
        }
        if ($channels !== []) {
            $query = $query->where('channel', 'IN', $channels);
        }
        if ($isActive !== null) {
            $query = $query->where('is_active', $isActive);
        }

        return $this->paginate($query, ['id' => 'ASC'], $params);
    }

    public function findActiveByEvent(NotificationEvent $event): array
    {
        /** @var Select $query */
        $query = $this->repository()
            ->select()
            ->where('event', $event->value)
            ->where('is_active', true)
            ->orderBy('id', 'ASC');

        /** @var list<NotificationRule> $result */
        $result = iterator_to_array($query->fetchAll(), false);

        return $result;
    }

    public function save(NotificationRule $rule): void
    {
        $this->persist($rule);
    }

    public function delete(NotificationRule $rule): void
    {
        $this->deleteEntity($rule);
    }
}
