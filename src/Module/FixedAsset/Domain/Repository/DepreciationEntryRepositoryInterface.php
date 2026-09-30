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

namespace App\Module\FixedAsset\Domain\Repository;

use App\Module\FixedAsset\Domain\Entity\DepreciationEntry;
use DateTimeImmutable;

interface DepreciationEntryRepositoryInterface
{
    /**
     * @return list<DepreciationEntry>
     */
    public function findByAsset(int $assetId): array;

    public function existsForPeriod(int $assetId, DateTimeImmutable $periodStart): bool;

    public function countByAsset(int $assetId): int;

    /**
     * Амортизация в разрезе активов за период: `assetId => {amount, entries, from, to}`.
     *
     * @return array<int, array{amount: int, entries: int, from: string, to: string}>
     */
    public function sumByAssets(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    public function save(DepreciationEntry $entry): void;

    /**
     * Жёсткое удаление всех проводок (тестовая очистка общей БД).
     */
    public function deleteAll(): void;
}
