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

namespace App\Module\FixedAsset\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\FixedAsset\Domain\Entity\FixedAsset;

/**
 * @implements PresenterInterface<FixedAsset>
 */
final readonly class FixedAssetPresenter implements PresenterInterface
{
    public function __construct(
        private ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof FixedAsset) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'inventoryNumber' => $value->getInventoryNumber(),
            'acquiredAt' => $value->getAcquiredAt()->format('Y-m-d'),
            'initialCost' => $value->getInitialCost(),
            'residualValue' => $value->getResidualValue(),
            'usefulLifeMonths' => $value->getUsefulLifeMonths(),
            'depreciationMethod' => $value->getDepreciationMethod(),
            'status' => $value->getStatus(),
            'accumulatedDepreciation' => $value->getAccumulatedDepreciation(),
            'bookValue' => $value->getBookValue(),
            'disposedAt' => $value->getDisposedAt()?->format('Y-m-d'),
            'walletId' => $value->getWallet()?->getId(),
            'walletName' => $value->getWallet()?->getName(),
            'categoryId' => $value->getCategory()?->getId(),
            'categoryName' => $value->getCategory()?->getName(),
            'legalEntityId' => $value->getLegalEntityId(),
            'departmentId' => $value->getDepartmentId(),
            'departmentName' => ($departmentId = $value->getDepartmentId()) === null ? null : $this->departmentRepository?->findById($departmentId)?->getName(),
            'model' => $value->getModel(),
            'serialNumber' => $value->getSerialNumber(),
            'color' => $value->getColor(),
            'assignedEmployeeId' => $value->getAssignedEmployeeId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
