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

namespace App\Module\Bizon365\Domain\Service;

use App\Module\Bizon365\Domain\ValueObject\MatchResult;
use App\Module\Bizon365\Domain\ValueObject\SyncResult;

interface Bizon365SyncServiceInterface
{
    public function syncWebinars(): SyncResult;

    public function syncViewers(int $webinarId): SyncResult;

    /**
     * @param array<string, scalar|null> $filters
     */
    public function syncOrders(array $filters = []): SyncResult;

    public function matchEntities(): MatchResult;

    /**
     * @return array{
     *     webinars: int,
     *     viewers: int,
     *     orders: int,
     *     unmatchedViewers: int,
     *     unmatchedOrders: int
     * }
     */
    public function status(): array;
}
