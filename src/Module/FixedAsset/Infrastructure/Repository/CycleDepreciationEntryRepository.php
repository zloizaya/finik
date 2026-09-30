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

namespace App\Module\FixedAsset\Infrastructure\Repository;

use App\Module\FixedAsset\Domain\Entity\DepreciationEntry;
use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleDepreciationEntryRepository extends AbstractCycleRepository implements DepreciationEntryRepositoryInterface
{
    protected function entityClass(): string
    {
        return DepreciationEntry::class;
    }

    public function findByAsset(int $assetId): array
    {
        /** @var list<DepreciationEntry> $entries */
        $entries = iterator_to_array(
            $this->repository()
                ->select()
                ->where('asset_id', $assetId)
                ->orderBy('period_start', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entries;
    }

    public function existsForPeriod(int $assetId, DateTimeImmutable $periodStart): bool
    {
        return $this->repository()
                ->select()
                ->where('asset_id', $assetId)
                ->andWhere('period_start', $periodStart)
                ->count() > 0;
    }

    public function countByAsset(int $assetId): int
    {
        return $this->repository()
            ->select()
            ->where('asset_id', $assetId)
            ->count();
    }

    public function sumByAssets(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        /** @var Select<DepreciationEntry> $select */
        $select = $this->repository()->select();

        if ($from !== null) {
            $select->andWhere('period_end', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('period_start', '<=', $to);
        }

        $result = [];
        /** @var DepreciationEntry $entry */
        foreach ($select->orderBy('asset_id', 'ASC')->fetchAll() as $entry) {
            $assetId = $entry->getAsset()->getId();
            if ($assetId === null) {
                continue;
            }

            $result[$assetId] ??= [
                'amount' => 0,
                'entries' => 0,
                'from' => $entry->getPeriodStart()->format('Y-m-d'),
                'to' => $entry->getPeriodEnd()->format('Y-m-d'),
            ];
            $result[$assetId]['amount'] += $entry->getAmount();
            $result[$assetId]['entries']++;
            $result[$assetId]['to'] = $entry->getPeriodEnd()->format('Y-m-d');
        }

        return $result;
    }

    public function save(DepreciationEntry $entry): void
    {
        $this->persist($entry);
    }

    public function deleteAll(): void
    {
        /** @var DepreciationEntry $entry */
        foreach ($this->repository()->findAll() as $entry) {
            $this->deleteEntity($entry);
        }
    }
}
