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

namespace App\Module\FixedAsset\Domain\Service;

use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\ValueObject\DepreciationRunResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface FixedAssetServiceInterface
{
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
     * @return list<FixedAsset>
     */
    public function findAll(?string $status = null, ?string $method = null, ?int $walletId = null, ?int $departmentId = null): array;

    public function findById(int $id): ?FixedAsset;

    public function create(
        string $name,
        string $inventoryNumber,
        DateTimeImmutable $acquiredAt,
        int $initialCost,
        int $residualValue,
        int $usefulLifeMonths,
        string $depreciationMethod,
        ?int $walletId,
        ?int $categoryId,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?string $model = null,
        ?string $serialNumber = null,
        ?string $color = null,
        ?int $assignedEmployeeId = null,
): FixedAsset;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): FixedAsset;

    public function dispose(int $id, DateTimeImmutable $date): FixedAsset;

    public function depreciate(int $assetId, ?DateTimeImmutable $asOf = null): DepreciationRunResult;

    public function depreciateAll(?DateTimeImmutable $asOf = null): DepreciationRunResult;

    /**
     * @return list<array{periodStart: string, periodEnd: string, amount: int, assetId: int}>
     */
    public function schedule(int $assetId, ?DateTimeImmutable $asOf = null): array;

    public function delete(int $id): void;

    public function restore(int $id): void;
}
