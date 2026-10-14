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

namespace App\Module\Crm\Infrastructure\Repository;

use App\Module\Crm\Domain\Entity\CrmEvent;
use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Throwable;

use function iterator_to_array;

/**
 * Журнал CRM-событий поверх Cycle ORM.
 */
final class CycleCrmEventRepository extends AbstractCycleRepository implements CrmEventRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmEvent::class;
    }

    public function save(CrmEvent $event): void
    {
        $this->persist($event);
    }

    public function findById(int $id): ?CrmEvent
    {
        $event = $this->repository()
            ->select()
            ->where('id', $id)
            ->fetchOne();

        return $event instanceof CrmEvent ? $event : null;
    }

    public function findByKey(CrmProvider $provider, string $externalId, CrmEventType $eventType): ?CrmEvent
    {
        $event = $this->repository()
            ->select()
            ->where('provider', $provider->value)
            ->andWhere('external_id', $externalId)
            ->andWhere('event_type', $eventType->value)
            ->fetchOne();

        return $event instanceof CrmEvent ? $event : null;
    }

    public function claim(CrmEvent $event): bool
    {
        try {
            $this->persist($event);

            return true;
        } catch (Throwable $e) {
            // Гонка двух одинаковых повторов: уникальный индекс
            // (provider, external_id, event_type) не дал вставить вторую строку.
            if ($this->findByKey(
                CrmProvider::from($event->getProvider()),
                $event->getExternalId(),
                CrmEventType::from($event->getEventType()),
            ) instanceof CrmEvent) {
                return false;
            }

            throw $e;
        }
    }

    public function findPage(
        PaginationParams $params,
        ?string $provider = null,
        ?string $eventType = null,
        ?string $status = null,
    ): PaginatedResult {
        /** @var Select<CrmEvent> $select */
        $select = $this->repository()->select();

        if ($provider !== null) {
            $select->where('provider', $provider);
        }

        if ($eventType !== null) {
            $select->andWhere('event_type', $eventType);
        }

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function findByCounterparty(int $counterpartyId, int $limit = 50): array
    {
        /** @var list<CrmEvent> $events */
        $events = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->fetchAll(),
            false,
        );

        return $events;
    }
}
