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

use App\Module\Bizon365\Domain\Entity\Bizon365Webinar;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface Bizon365WebinarRepositoryInterface
{
    public function findById(int $id): ?Bizon365Webinar;

    public function findByExternalId(string $externalId): ?Bizon365Webinar;

    /** @return PaginatedResult<Bizon365Webinar> */
    public function page(
        ?string $type,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        PaginationParams $params,
    ): PaginatedResult;

    /** @return list<Bizon365Webinar> */
    public function findAll(): array;

    public function save(Bizon365Webinar $webinar): void;

    public function count(): int;
}
