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

namespace App\Module\Bizon365\Domain\Repository;

use App\Module\Bizon365\Domain\Entity\Bizon365Viewer;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface Bizon365ViewerRepositoryInterface
{
    public function findByWebinarAndExternalId(int $webinarId, string $externalViewerId): ?Bizon365Viewer;

    /** @return list<Bizon365Viewer> */
    public function findByWebinar(int $webinarId): array;

    /** @return PaginatedResult<Bizon365Viewer> */
    public function pageByWebinar(int $webinarId, PaginationParams $params): PaginatedResult;

    /** @return list<Bizon365Viewer> */
    public function findUnmatched(int $limit = 500): array;

    /** @return list<Bizon365Viewer> */
    public function findByCounterparty(int $counterpartyId): array;

    public function save(Bizon365Viewer $viewer): void;

    /** @param iterable<Bizon365Viewer> $viewers */
    public function saveMany(iterable $viewers): void;

    public function count(): int;

    public function countUnmatched(): int;
}
