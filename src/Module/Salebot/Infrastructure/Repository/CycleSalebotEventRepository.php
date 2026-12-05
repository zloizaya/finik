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

namespace App\Module\Salebot\Infrastructure\Repository;

use App\Module\Salebot\Domain\Entity\SalebotEvent;
use App\Module\Salebot\Domain\Repository\SalebotEventRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleSalebotEventRepository extends AbstractCycleRepository implements SalebotEventRepositoryInterface
{
    protected function entityClass(): string
    {
        return SalebotEvent::class;
    }

    public function existsByDedupeKey(string $dedupeKey): bool
    {
        return $this->repository()
            ->select()
            ->where('dedupe_key', $dedupeKey)
            ->count() > 0;
    }

    public function findByDedupeKey(string $dedupeKey): ?SalebotEvent
    {
        $event = $this->repository()
            ->select()
            ->where('dedupe_key', $dedupeKey)
            ->fetchOne();

        return $event instanceof SalebotEvent ? $event : null;
    }

    public function save(SalebotEvent $event): void
    {
        $this->persist($event);
    }
}
