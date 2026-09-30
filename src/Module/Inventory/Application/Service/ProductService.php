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

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Exception\ProductHasMovementsException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\ProductSkuAlreadyExistsException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_key_exists;
use function is_bool;

final class ProductService implements ProductServiceInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockMovementRepositoryInterface $movementRepository,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?bool $activeOnly = null,
        ?string $search = null,
    ): PaginatedResult {
        return $this->productRepository->findPage($params, $activeOnly, $search);
    }

    public function findAll(?bool $activeOnly = null, ?string $search = null): array
    {
        return $this->productRepository->findAll($activeOnly, $search);
    }

    public function findById(int $id): ?Product
    {
        return $this->productRepository->findById($id);
    }

    public function findOrFail(int $id): Product
    {
        $product = $this->productRepository->findById($id);

        if ($product === null) {
            throw ProductNotFoundException::forId($id);
        }

        return $product;
    }

    public function create(
        string $sku,
        string $name,
        string $unit,
        int $costPrice,
        int $salePrice,
        ?int $vatRate,
    ): Product {
        // Проверка по нормализованному SKU (trim), как его сохранит сущность:
        // иначе " SKU " прошёл бы проверку и упал бы на уникальном индексе.
        $sku = trim($sku);

        if ($this->productRepository->existsSku($sku)) {
            throw ProductSkuAlreadyExistsException::forSku($sku);
        }

        $product = new Product($sku, $name, $unit, $costPrice, $salePrice, $vatRate);
        $this->productRepository->save($product);

        return $product;
    }

    public function update(int $id, array $fields): Product
    {
        $product = $this->findOrFail($id);

        if (array_key_exists('sku', $fields)) {
            $sku = trim((string) $fields['sku']);

            if ($this->productRepository->existsSku($sku, $id)) {
                throw ProductSkuAlreadyExistsException::forSku($sku);
            }
        }

        $product->changeProfile(
            sku: array_key_exists('sku', $fields) ? (string) $fields['sku'] : null,
            name: array_key_exists('name', $fields) ? (string) $fields['name'] : null,
            unit: array_key_exists('unit', $fields) ? (string) $fields['unit'] : null,
        );

        // Поля, где null — осмысленное значение (сброс ставки НДС), меняются
        // по наличию ключа: array_key_exists, а не isset (isset на null = false).
        if (array_key_exists('costPrice', $fields)) {
            $product->changeCostPrice((int) $fields['costPrice']);
        }

        if (array_key_exists('salePrice', $fields)) {
            $product->changeSalePrice((int) $fields['salePrice']);
        }

        if (array_key_exists('vatRate', $fields)) {
            $vatRate = $fields['vatRate'];
            // Пустая строка равносильна null (приём очистки nullable-полей в API).
            $product->changeVatRate(
                $vatRate === null || $vatRate === '' ? null : (int) $vatRate,
            );
        }

        if (array_key_exists('isActive', $fields)) {
            if ((bool) $fields['isActive']) {
                $product->activate();
            } else {
                $product->deactivate();
            }
        }

        $this->productRepository->save($product);

        return $product;
    }

    public function activate(int $id): Product
    {
        $product = $this->findOrFail($id);
        $product->activate();
        $this->productRepository->save($product);

        return $product;
    }

    public function deactivate(int $id): Product
    {
        $product = $this->findOrFail($id);
        $product->deactivate();
        $this->productRepository->save($product);

        return $product;
    }

    public function delete(int $id): void
    {
        $product = $this->findOrFail($id);

        // Движения удаляются каскадом на уровне БД — но тогда оценка и остатки
        // молча потеряли бы историю, поэтому явный запрет (как у сотрудника/ФОТ).
        if ($this->movementRepository->hasAny($id)) {
            throw new ProductHasMovementsException();
        }

        $this->productRepository->delete($product);
    }
}
