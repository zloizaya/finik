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

namespace App\Module\Inventory\Application\Service;

use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Exception\WarehouseNameAlreadyExistsException;
use App\Module\Inventory\Domain\Exception\WarehouseNotEmptyException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\WarehouseServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_key_exists;

final class WarehouseService implements WarehouseServiceInterface
{
    public function __construct(
        private readonly WarehouseRepositoryInterface $warehouseRepository,
        private readonly StockMovementRepositoryInterface $movementRepository,
    ) {
    }

    public function findPage(PaginationParams $params, ?string $search = null): PaginatedResult
    {
        return $this->warehouseRepository->findPage($params, $search);
    }

    public function findAll(?string $search = null): array
    {
        return $this->warehouseRepository->findAll($search);
    }

    public function findById(int $id): ?Warehouse
    {
        return $this->warehouseRepository->findById($id);
    }

    public function findOrFail(int $id): Warehouse
    {
        $warehouse = $this->warehouseRepository->findById($id);

        if ($warehouse === null) {
            throw WarehouseNotFoundException::forId($id);
        }

        return $warehouse;
    }

    public function create(
        string $name,
        ?string $address,
        ?string $code = null,
        bool $isActive = true,
        ?int $legalEntityId = null,
    ): Warehouse {
        // Проверка по нормализованному названию (trim), как его сохранит сущность.
        $name = trim($name);

        if ($this->warehouseRepository->existsName($name)) {
            throw WarehouseNameAlreadyExistsException::forName($name);
        }

        $warehouse = new Warehouse($name, $address, $code, $isActive, $legalEntityId);
        $this->warehouseRepository->save($warehouse);

        return $warehouse;
    }

    public function update(int $id, array $fields): Warehouse
    {
        $warehouse = $this->findOrFail($id);

        if (array_key_exists('name', $fields)) {
            $name = trim((string) $fields['name']);

            if ($this->warehouseRepository->existsName($name, $id)) {
                throw WarehouseNameAlreadyExistsException::forName($name);
            }
        }

        if (array_key_exists('name', $fields)) {
            $warehouse->changeName((string) $fields['name']);
        }

        // Пустая строка в address = очистить адрес (isset() на null дал бы false).
        // Сущность пустую строку не принимает, поэтому приводим её к null.
        if (array_key_exists('address', $fields)) {
            $address = $fields['address'];
            $warehouse->changeAddress(
                $address === null || (string) $address === '' ? null : (string) $address,
            );
        }

        if (array_key_exists('code', $fields)) {
            $code = $fields['code'];
            $warehouse->changeCode($code === null || (string) $code === '' ? null : (string) $code);
        }

        if (array_key_exists('isActive', $fields)) {
            if ((bool) $fields['isActive']) {
                $warehouse->activate();
            } else {
                $warehouse->deactivate();
            }
        }

        if (array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'];
            $warehouse->changeLegalEntityId(
                $legalEntityId === null || $legalEntityId === '' ? null : (int) $legalEntityId,
            );
        }

        $this->warehouseRepository->save($warehouse);

        return $warehouse;
    }

    public function delete(int $id): void
    {
        $warehouse = $this->findOrFail($id);

        // По складу с движениями удаление запрещено: движения — источник остатков
        // и оценки, каскад потерял бы историю (409).
        if ($this->movementRepository->hasAny(null, $id)) {
            throw new WarehouseNotEmptyException();
        }

        $this->warehouseRepository->delete($warehouse);
    }
}
