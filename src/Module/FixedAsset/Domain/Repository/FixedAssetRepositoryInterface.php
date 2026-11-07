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

use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface FixedAssetRepositoryInterface
{
    public function findById(int $id): ?FixedAsset;

    public function findWithDeleted(int $id): ?FixedAsset;

    /**
     * @return list<FixedAsset>
     */
    /**
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам
     * @return list<FixedAsset>
     */
    public function findAll(
        ?string $status = null,
        ?string $method = null,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * @return PaginatedResult<FixedAsset>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $method = null,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): PaginatedResult;

    /**
     * Активные активы, для которых ещё не начислена амортизация за текущий месяц.
     *
     * @return list<FixedAsset>
     */
    public function findActiveForDepreciation(?\DateTimeImmutable $asOf = null): array;

    public function existsInventoryNumber(string $inventoryNumber, ?int $exceptId = null): bool;

    public function save(FixedAsset $asset): void;

    /**
     * Полное (жёсткое) удаление всех карточек вместе с проводками амортизации —
     * для тестовой очистки общей БД.
     */
    public function deleteAll(): void;

    public function delete(FixedAsset $asset): void;

    public function restore(FixedAsset $asset): void;
}
