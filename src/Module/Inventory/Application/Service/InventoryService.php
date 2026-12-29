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
use App\Module\Inventory\Domain\Entity\Stock;
use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\InventoryServiceInterface;
use App\Module\Inventory\Domain\Service\StockCalculator;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Module\Inventory\Domain\ValueObject\StockBalance;
use App\Module\Inventory\Domain\ValueObject\StockTurnoverItem;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function max;
use function min;
use function usort;

final class InventoryService implements InventoryServiceInterface
{
    public function __construct(
        private readonly StockServiceInterface $stockService,
        private readonly StockRepositoryInterface $stockRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly WarehouseRepositoryInterface $warehouseRepository,
        private readonly StockMovementRepositoryInterface $movementRepository,
        private readonly StockCalculator $stockCalculator,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function getStock(int $productId, int $warehouseId): StockBalance
    {
        $product = $this->findProduct($productId);
        $warehouse = $this->findWarehouse($warehouseId);
        $stock = $this->stockRepository->findByProductWarehouse($productId, $warehouseId);

        return $this->toBalance($product, $warehouse, $stock);
    }

    public function listStock(?int $warehouseId = null, ?int $productId = null): array
    {
        if ($warehouseId !== null) {
            $this->findWarehouse($warehouseId);
        }
        if ($productId !== null) {
            $this->findProduct($productId);
        }

        $stocks = $this->stockRepository->findAll($warehouseId, $productId);
        $productIds = [];
        $warehouseIds = [];
        foreach ($stocks as $stock) {
            $productIds[$stock->getProductId()] = true;
            $warehouseIds[$stock->getWarehouseId()] = true;
        }

        $products = [];
        foreach ($this->productRepository->findByIds(array_keys($productIds)) as $product) {
            $id = $product->getId();
            if ($id !== null) {
                $products[$id] = $product;
            }
        }
        $warehouses = [];
        foreach ($this->warehouseRepository->findAll() as $warehouse) {
            $id = $warehouse->getId();
            if ($id !== null) {
                $warehouses[$id] = $warehouse;
            }
        }

        $result = [];
        foreach ($stocks as $stock) {
            $product = $products[$stock->getProductId()] ?? null;
            $warehouse = $warehouses[$stock->getWarehouseId()] ?? null;
            if ($product === null || $warehouse === null) {
                continue;
            }
            $result[] = $this->toBalance($product, $warehouse, $stock);
        }

        return $result;
    }

    public function reserve(int $productId, int $warehouseId, int $quantity): StockBalance
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Reserve quantity must be positive.');
        }

        return $this->database->transaction(function () use ($productId, $warehouseId, $quantity): StockBalance {
            $product = $this->findProduct($productId);
            $warehouse = $this->findWarehouse($warehouseId);
            $stock = $this->lockOrCreateStock($product, $warehouse);

            if ($quantity > $stock->getAvailable()) {
                throw InsufficientStockException::forProduct(
                    $product->getName(),
                    $quantity,
                    $stock->getAvailable(),
                );
            }

            $stock->reserve($quantity);
            $this->stockRepository->save($stock);

            return $this->toBalance($product, $warehouse, $stock);
        });
    }

    public function unreserve(int $productId, int $warehouseId, int $quantity): StockBalance
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Unreserve quantity must be positive.');
        }

        return $this->database->transaction(function () use ($productId, $warehouseId, $quantity): StockBalance {
            $product = $this->findProduct($productId);
            $warehouse = $this->findWarehouse($warehouseId);
            $stock = $this->stockRepository->lockByProductWarehouse($productId, $warehouseId);

            if ($stock === null) {
                throw new InvalidArgumentException('Cannot unreserve more than reserved quantity.');
            }
            if ($quantity > $stock->getReserve()) {
                throw new InvalidArgumentException('Cannot unreserve more than reserved quantity.');
            }

            $stock->unreserve($quantity);
            $this->stockRepository->save($stock);

            return $this->toBalance($product, $warehouse, $stock);
        });
    }

    public function createMovement(
        int $productId,
        int $warehouseId,
        StockMovementType $type,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
        ?int $toWarehouseId = null,
        ?int $documentId = null,
        ?string $documentNumber = null,
        ?string $comment = null,
    ): StockMovement {
        return $this->stockService->create(
            $productId,
            $warehouseId,
            $type,
            $quantity,
            $unitCost,
            $date,
            $transactionId,
            $toWarehouseId,
            $documentId,
            $documentNumber,
            $comment,
        );
    }

    public function findMovements(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->stockService->findPage($params, $productId, $warehouseId, $type, $from, $to);
    }

    public function getMovement(int $id): StockMovement
    {
        $movement = $this->movementRepository->findById($id);
        if ($movement === null) {
            throw StockMovementNotFoundException::forId($id);
        }

        return $movement;
    }

    public function getTurnover(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $warehouseId = null,
        ?int $productId = null,
    ): array {
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException('Period start must not be after period end.');
        }
        if ($warehouseId !== null) {
            $this->findWarehouse($warehouseId);
        }
        if ($productId !== null) {
            $this->findProduct($productId);
        }

        $fromDate = $from?->format('Y-m-d');
        $toDate = $to?->format('Y-m-d');

        /** @var array<string, array{productId: int, warehouseId: int, opening: int, incoming: int, outgoing: int, closing: int}> $aggregates */
        $aggregates = [];

        foreach ($this->movementRepository->findAll() as $movement) {
            $movementProductId = $movement->getProduct()->getId();
            if ($movementProductId === null) {
                continue;
            }
            if ($productId !== null && $movementProductId !== $productId) {
                continue;
            }

            $date = $movement->getDate()->format('Y-m-d');
            if ($toDate !== null && $date > $toDate) {
                continue;
            }

            /** @var array<int, int> $legs */
            $legs = [];
            $sourceId = $movement->getWarehouse()->getId();
            if ($sourceId !== null) {
                $type = $movement->getTypeEnum();
                if ($type === StockMovementType::MOVE) {
                    $legs[$sourceId] = -$movement->getQuantity();
                    $destinationId = $movement->getToWarehouseId();
                    if ($destinationId !== null) {
                        $legs[$destinationId] = $movement->getQuantity();
                    }
                } else {
                    $legs[$sourceId] = $movement->getSignedQuantity();
                }
            }

            foreach ($legs as $legWarehouseId => $effect) {
                if ($warehouseId !== null && $legWarehouseId !== $warehouseId) {
                    continue;
                }
                $key = $movementProductId . ':' . $legWarehouseId;
                if (!array_key_exists($key, $aggregates)) {
                    $aggregates[$key] = [
                        'productId' => $movementProductId,
                        'warehouseId' => $legWarehouseId,
                        'opening' => 0,
                        'incoming' => 0,
                        'outgoing' => 0,
                        'closing' => 0,
                    ];
                }

                if ($fromDate !== null && $date < $fromDate) {
                    $aggregates[$key]['opening'] += $effect;
                } else {
                    if ($effect > 0) {
                        $aggregates[$key]['incoming'] += $effect;
                    } elseif ($effect < 0) {
                        $aggregates[$key]['outgoing'] += -$effect;
                    }
                }
                $aggregates[$key]['closing'] += $effect;
            }
        }

        $productIds = array_values(array_unique(array_column($aggregates, 'productId')));
        $products = [];
        foreach ($this->productRepository->findByIds($productIds) as $product) {
            $id = $product->getId();
            if ($id !== null) {
                $products[$id] = $product;
            }
        }
        $warehouses = [];
        foreach ($this->warehouseRepository->findAll() as $warehouse) {
            $id = $warehouse->getId();
            if ($id !== null) {
                $warehouses[$id] = $warehouse;
            }
        }

        $items = [];
        foreach ($aggregates as $aggregate) {
            $product = $products[$aggregate['productId']] ?? null;
            $warehouse = $warehouses[$aggregate['warehouseId']] ?? null;
            if ($product === null || $warehouse === null) {
                continue;
            }
            $items[] = new StockTurnoverItem(
                product: $product,
                warehouse: $warehouse,
                openingQuantity: $aggregate['opening'],
                incomingQuantity: $aggregate['incoming'],
                outgoingQuantity: $aggregate['outgoing'],
                closingQuantity: $aggregate['closing'],
            );
        }

        usort(
            $items,
            static function (StockTurnoverItem $a, StockTurnoverItem $b): int {
                $left = ($a->product->getId() ?? 0) * 1_000_000 + ($a->warehouse->getId() ?? 0);
                $right = ($b->product->getId() ?? 0) * 1_000_000 + ($b->warehouse->getId() ?? 0);

                return $left <=> $right;
            },
        );

        return $items;
    }

    public function recalculateStock(): int
    {
        return $this->database->transaction(function (): int {
            $movements = $this->movementRepository->findAll();
            $byProduct = [];
            foreach ($movements as $movement) {
                $pid = $movement->getProduct()->getId();
                if ($pid !== null) {
                    $byProduct[$pid][] = $movement;
                }
            }

            $existing = [];
            foreach ($this->stockRepository->findAll() as $stock) {
                $existing[$stock->getProductId() . ':' . $stock->getWarehouseId()] = $stock;
            }

            $products = [];
            foreach ($this->productRepository->findByIds(array_keys($byProduct)) as $product) {
                $id = $product->getId();
                if ($id !== null) {
                    $products[$id] = $product;
                }
            }
            $warehouses = [];
            foreach ($this->warehouseRepository->findAll() as $warehouse) {
                $id = $warehouse->getId();
                if ($id !== null) {
                    $warehouses[$id] = $warehouse;
                }
            }

            /** @var array<string, array{product: Product, warehouse: Warehouse, quantity: int}> $computed */
            $computed = [];
            foreach ($byProduct as $pid => $productMovements) {
                $product = $products[$pid] ?? null;
                if ($product === null) {
                    continue;
                }
                /** @var array<int, true> $warehouseIds */
                $warehouseIds = [];
                foreach ($productMovements as $movement) {
                    $sourceId = $movement->getWarehouse()->getId();
                    if ($sourceId !== null) {
                        $warehouseIds[$sourceId] = true;
                    }
                    $destinationId = $movement->getToWarehouseId();
                    if ($destinationId !== null) {
                        $warehouseIds[$destinationId] = true;
                    }
                }
                foreach (array_keys($warehouseIds) as $wid) {
                    $warehouse = $warehouses[$wid] ?? null;
                    if ($warehouse === null) {
                        continue;
                    }
                    $computed[$pid . ':' . $wid] = [
                        'product' => $product,
                        'warehouse' => $warehouse,
                        'quantity' => $this->stockCalculator->calculateQuantity($productMovements, $wid),
                    ];
                }
            }

            $count = 0;
            foreach ($computed as $key => $row) {
                $stock = $existing[$key] ?? new Stock(
                    productId: (int) $row['product']->getId(),
                    warehouseId: (int) $row['warehouse']->getId(),
                    quantity: 0,
                    reserve: 0,
                    minStock: $row['product']->getMinStock(),
                );
                if ($stock->getReserve() > $row['quantity']) {
                    $stock->changeReserve($row['quantity']);
                }
                $stock->changeQuantity($row['quantity']);
                $this->stockRepository->save($stock);
                unset($existing[$key]);
                ++$count;
            }
            foreach ($existing as $stale) {
                $this->stockRepository->delete($stale);
            }

            return $count;
        });
    }

    private function lockOrCreateStock(Product $product, Warehouse $warehouse): Stock
    {
        $productId = $product->getId() ?? 0;
        $warehouseId = $warehouse->getId() ?? 0;
        $stock = $this->stockRepository->lockByProductWarehouse($productId, $warehouseId);
        if ($stock !== null) {
            return $stock;
        }

        $quantity = $this->movementRepository->findQuantity($productId, $warehouseId);
        $stock = new Stock(
            productId: $productId,
            warehouseId: $warehouseId,
            quantity: max(0, $quantity),
            reserve: 0,
            minStock: $product->getMinStock(),
        );
        $this->stockRepository->save($stock);

        return $stock;
    }

    private function toBalance(Product $product, Warehouse $warehouse, ?Stock $stock): StockBalance
    {
        $quantity = $stock?->getQuantity() ?? 0;
        $cost = $product->getCostPriceOrNull();
        $available = $cost !== null;
        $total = $available && $quantity > 0 ? $quantity * $cost : 0;

        return new StockBalance(
            product: $product,
            warehouse: $warehouse,
            quantity: $quantity,
            reserve: $stock?->getReserve() ?? 0,
            minStock: $stock?->getMinStock() ?? $product->getMinStock(),
            costPrice: $product->getCostPrice(),
            costPriceSet: $available,
            averageUnitCost: $available && $quantity > 0 ? $cost : 0,
            totalValue: $total,
            valuationAvailable: $available,
            valuationMethod: 'product_cost',
        );
    }

    private function findProduct(int $id): Product
    {
        $product = $this->productRepository->findById($id);
        if ($product === null) {
            throw ProductNotFoundException::forId($id);
        }

        return $product;
    }

    private function findWarehouse(int $id): Warehouse
    {
        $warehouse = $this->warehouseRepository->findById($id);
        if ($warehouse === null) {
            throw WarehouseNotFoundException::forId($id);
        }

        return $warehouse;
    }
}
