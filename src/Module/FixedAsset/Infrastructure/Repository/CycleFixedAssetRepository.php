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

use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleFixedAssetRepository extends AbstractCycleRepository implements FixedAssetRepositoryInterface
{
    protected function entityClass(): string
    {
        return FixedAsset::class;
    }

    public function findById(int $id): ?FixedAsset
    {
        $asset = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $asset instanceof FixedAsset ? $asset : null;
    }

    public function findWithDeleted(int $id): ?FixedAsset
    {
        $asset = $this->repository()->findByPK($id);

        return $asset instanceof FixedAsset ? $asset : null;
    }

    public function findAll(
        ?string $status = null,
        ?string $method = null,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $select = $this->criteriaSelect($status, $method, $walletId, $projectId, $legalEntityFilter);
        $select->orderBy('id', 'ASC');

        /** @var list<FixedAsset> $assets */
        $assets = iterator_to_array($select->fetchAll(), false);

        if ($departmentId !== null) {
            $assets = array_values(array_filter(
                $assets,
                static fn (FixedAsset $asset): bool => $asset->getDepartmentId() === $departmentId,
            ));
        }

        return $assets;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $method = null,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($status, $method, $walletId, null, $legalEntityFilter, $departmentId),
            ['id' => 'ASC'],
            $params,
        );
    }

    public function findActiveForDepreciation(?DateTimeImmutable $asOf = null): array
    {
        $asOf ??= new DateTimeImmutable('today');

        /** @var list<FixedAsset> $assets */
        $assets = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deleted_at', null)
                ->andWhere('status', 'active')
                ->andWhere('acquired_at', '<=', $asOf)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $assets;
    }

    public function existsInventoryNumber(string $inventoryNumber, ?int $exceptId = null): bool
    {
        // Удалённые (soft delete) строки тоже занимают инвентарный номер: уникальный
        // индекс глобальный, поэтому повторное использование номера после удаления
        // упёрлось бы в нарушение индекса (500). Отдаём 409 на уровне домена.
        $select = $this->repository()
            ->select()
            ->where('inventory_number', $inventoryNumber);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(FixedAsset $asset): void
    {
        $this->persist($asset);
    }

    public function deleteAll(): void
    {
        /** @var FixedAsset $asset */
        foreach ($this->repository()->findAll() as $asset) {
            $this->deleteEntity($asset);
        }
    }

    public function delete(FixedAsset $asset): void
    {
        $asset->markDeleted();
        $this->persist($asset);
    }

    public function restore(FixedAsset $asset): void
    {
        $asset->restore();
        $this->persist($asset);
    }

    /**
     * @return Select<FixedAsset>
     */
    private function criteriaSelect(
        ?string $status,
        ?string $method,
        ?int $walletId,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): Select {
        /** @var Select<FixedAsset> $select */
        $select = $this->repository()->select()->where('deleted_at', null);

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        if ($method !== null) {
            $select->andWhere('depreciation_method', $method);
        }

        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }

        if ($projectId !== null) {
            $select->andWhere('project_id', $projectId);
        }

        if ($legalEntityFilter !== null) {
            $select->andWhere('legal_entity_id', 'IN', $legalEntityFilter);
        }

        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }

        return $select;
    }
}
