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

use App\Module\Crm\Domain\Entity\AmoEvent;
use App\Module\Crm\Domain\Repository\AmoEventRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleAmoEventRepository extends AbstractCycleRepository implements AmoEventRepositoryInterface
{
    protected function entityClass(): string
    {
        return AmoEvent::class;
    }

    public function find(string $accountId, string $amoEventId): ?AmoEvent
    {
        $entity = $this->repository()
            ->select()
            ->where('account_id', $accountId)
            ->where('amo_event_id', $amoEventId)
            ->fetchOne();

        return $entity instanceof AmoEvent ? $entity : null;
    }

    public function save(AmoEvent $event): void
    {
        $this->persist($event);
    }
}
