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
use App\Module\Inventory\Domain\Exception\StockMovementNotEditableException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementOutOfStockOnDateException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\InventoryValuationCalculator;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Module\Inventory\Domain\ValueObject\InventoryValuation;
use App\Module\Inventory\Domain\ValueObject\StockBalance;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_column;
use function array_key_exists;
use function array_unique;
use function array_values;

final class StockService implements StockServiceInterface
{
    public function __construct(
        private readonly StockMovementRepositoryInterface $movementRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly WarehouseRepositoryInterface $warehouseRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly InventoryValuationCalculator $valuationCalculator,
        private readonly DatabaseInterface $database,
        private readonly StockRepositoryInterface $stockRepository,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult {
        return $this->movementRepository->findPage($params, $productId, $warehouseId, $type, $from, $to);
    }

    public function findMovementById(int $id): ?StockMovement
    {
        return $this->movementRepository->findById($id);
    }

    public function findOrFail(int $id): StockMovement
    {
        $movement = $this->movementRepository->findById($id);

        if ($movement === null) {
            throw StockMovementNotFoundException::forId($id);
        }

        return $movement;
    }

    public function receive(
        int $productId,
        int $warehouseId,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
    ): StockMovement {
        $product = $this->findProduct($productId);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }

        // Приход без входной цены недопустим: остаётся только нулевая стоимость,
        // и оценка запасов потеряла бы смысл. Фолбэк — себестоимость карточки.
        $unitCost ??= $product->getCostPrice();

        if ($unitCost <= 0) {
            throw new InvalidArgumentException('Unit cost must be positive for incoming stock.');
        }

        return $this->create(
            $productId,
            $warehouseId,
            StockMovementType::IN,
            $quantity,
            $unitCost,
            $date,
            $transactionId,
        );
    }

    public function issue(
        int $productId,
        int $warehouseId,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
    ): StockMovement {
        $product = $this->findProduct($productId);
        $this->findWarehouse($warehouseId);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }

        if ($unitCost !== null && $unitCost < 0) {
            throw new InvalidArgumentException('Unit cost must not be negative.');
        }

        // Понятная ошибка по текущему остатку; повторная проверка по дате движения
        // (списание задним числом) выполняется в create().
        $available = $this->movementRepository->findQuantity($productId, $warehouseId);

        if ($available < $quantity) {
            throw InsufficientStockException::forProduct($product->getName(), $quantity, $available);
        }

        return $this->create(
            $productId,
            $warehouseId,
            StockMovementType::OUT,
            $quantity,
            $unitCost,
            $date,
            $transactionId,
        );
    }

    public function adjust(
        int $productId,
        int $warehouseId,
        int $actualQuantity,
        DateTimeImmutable $date,
    ): StockMovement {
        $this->findProduct($productId);
        $this->findWarehouse($warehouseId);

        if ($actualQuantity < 0) {
            throw new InvalidArgumentException('Actual quantity must not be negative.');
        }

        // Факт сверяется с остатком на дату инвентаризации: иначе инвентаризация
        // задним числом посчитала бы разницу от сегодняшнего остатка.
        $current = $this->movementRepository->findQuantity($productId, $warehouseId, $date);
        $delta = $actualQuantity - $current;

        if ($delta === 0) {
            throw new InvalidArgumentException('Actual quantity equals the current stock balance.');
        }

        return $this->create(
            $productId,
            $warehouseId,
            StockMovementType::ADJUSTMENT,
            $delta,
            null,
            $date,
        );
    }

    public function create(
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
        ?int $dealId = null,
    ): StockMovement {
        // FOR UPDATE по последнему движению пары сериализует параллельные
        // создания: проверка «остаток не уходит в минус» видит чужую запись.
        return $this->database->transaction(function () use ($productId, $warehouseId, $type, $quantity, $unitCost, $date, $transactionId, $toWarehouseId, $documentId, $documentNumber, $comment, $dealId): StockMovement {
            $this->movementRepository->lockPair($productId, $warehouseId);

            if ($type === StockMovementType::MOVE) {
                if ($toWarehouseId === null || $toWarehouseId <= 0) {
                    throw new InvalidArgumentException('Destination warehouse is required for move movement.');
                }
                if ($toWarehouseId === $warehouseId) {
                    throw new InvalidArgumentException('Source and destination warehouses must differ.');
                }
                $this->movementRepository->lockPair($productId, $toWarehouseId);
            } elseif ($toWarehouseId !== null) {
                throw new InvalidArgumentException('Destination warehouse is only allowed for move movement.');
            }

            $product = $this->findProduct($productId);
            $warehouse = $this->findWarehouse($warehouseId);
            $destinationWarehouse = $toWarehouseId !== null ? $this->findWarehouse($toWarehouseId) : null;

            if ($unitCost !== null && $unitCost < 0) {
                throw new InvalidArgumentException('Unit cost must not be negative.');
            }
            if ($documentId !== null && $documentId <= 0) {
                throw new InvalidArgumentException('Document ID must be positive.');
            }

            $movement = new StockMovement(
                product: $product,
                warehouse: $warehouse,
                type: $type,
                quantity: $quantity,
                date: $date,
                unitCost: $unitCost,
                transactionId: $transactionId,
                toWarehouseId: $toWarehouseId,
                documentId: $documentId,
                documentNumber: $documentNumber,
                comment: $comment,
                dealId: $dealId,
            );

            // Нехватка остатка проверяется по остатку на дату движения: списание
            // задним числом не должно уводить остаток «на тот день» в минус.
            $signed = self::sourceEffect($type, $quantity);

            if ($signed < 0) {
                $available = $this->movementRepository->findQuantity($productId, $warehouseId, $date);

                if ($available + $signed < 0) {
                    throw InsufficientStockException::forProduct($product->getName(), -$signed, $available);
                }
            }

            if ($transactionId !== null) {
                $this->findTransaction($transactionId);
            }

            // Постоянные остатки обновляются в той же транзакции, что и движение.
            $sourceStock = $this->getOrCreateStock($product, $warehouse);
            $destinationStock = $destinationWarehouse !== null
                ? $this->getOrCreateStock($product, $destinationWarehouse)
                : null;

            $this->applyStockDelta(
                $sourceStock,
                $signed,
                $type === StockMovementType::DEMAND ? $quantity : 0,
                $product,
            );
            if ($destinationStock !== null) {
                $this->applyStockDelta($destinationStock, $quantity, 0, $product);
            }

            $this->movementRepository->save($movement);
            $this->stockRepository->save($sourceStock);
            if ($destinationStock !== null) {
                $this->stockRepository->save($destinationStock);
            }

            return $movement;
        });
    }

    public function update(int $id, array $fields): StockMovement
    {
        return $this->database->transaction(function () use ($id, $fields): StockMovement {
            $movement = $this->findOrFail($id);
            $productId = $movement->getProduct()->getId() ?? 0;
            $oldSourceId = $movement->getWarehouse()->getId() ?? 0;
            $this->movementRepository->lockPair($productId, $oldSourceId);
            $toWarehouseId = $movement->getToWarehouseId();
            if ($toWarehouseId !== null) {
                $this->movementRepository->lockPair($productId, $toWarehouseId);
            }

            $type = $movement->getTypeEnum();
            // Движение инвентаризации задано разницей: менять его нельзя — иначе
            // «фактический» остаток перестал бы сходиться с остатком по движениям.
            if ($type === StockMovementType::ADJUSTMENT || $type === StockMovementType::INVENTORY) {
                throw new StockMovementNotEditableException();
            }

            $oldEffects = self::effectMap(
                $type,
                $oldSourceId,
                $movement->getToWarehouseId(),
                $movement->getQuantity(),
            );

            $newDate = array_key_exists('date', $fields)
                ? new DateTimeImmutable((string) $fields['date'], new DateTimeZone('UTC'))
                : $movement->getDate();

            $warehouse = array_key_exists('warehouseId', $fields)
                ? $this->findWarehouse((int) $fields['warehouseId'])
                : $movement->getWarehouse();
            $newSourceId = $warehouse->getId() ?? 0;

            $quantity = array_key_exists('quantity', $fields)
                ? (int) $fields['quantity']
                : $movement->getQuantity();

            $movement->changeQuantity($quantity);
            $newEffects = self::effectMap(
                $type,
                $newSourceId,
                $movement->getToWarehouseId(),
                $quantity,
            );

            // Проверка нехватки: остаток на новую дату считается БЕЗ самого движения
            // (иначе оно учитывалось бы дважды), и к нему прибавляется новое значение.
            $movementId = $movement->getId() ?? 0;
            $newSourceEffect = $newEffects[$newSourceId] ?? 0;

            if ($newSourceEffect < 0) {
                $available = $this->movementRepository->findQuantity(
                    $productId,
                    $newSourceId,
                    $newDate,
                    $movementId,
                );

                if ($available < -$newSourceEffect) {
                    throw InsufficientStockException::forProduct(
                        $movement->getProduct()->getName(),
                        -$newSourceEffect,
                        $available,
                    );
                }
            }

            // Проверка на дату движения выше не покрывает случай «остаток держался
            // более поздним расходом»: уменьшение прихода или перенос даты тоже
            // могут увести остаток в минус на последующих датах.
            $this->assertBalanceStaysNonNegative(
                $movement,
                $newSourceId,
                $newSourceEffect,
                $newDate,
            );

            // Если движение перенесено с другого склада, старый склад теряет его
            // прежний положительный вклад — проверяем и его.
            if ($oldSourceId !== $newSourceId && ($oldEffects[$oldSourceId] ?? 0) > 0) {
                $this->assertBalanceStaysNonNegative($movement, $oldSourceId, null, $newDate);
            }

            // Постоянные остатки: применяем разницу нового и старого эффекта.
            $warehouseEntities = [$oldSourceId => $movement->getWarehouse(), $newSourceId => $warehouse];
            foreach ($oldEffects as $warehouseId => $effect) {
                if ($warehouseId !== $oldSourceId && $warehouseId !== $newSourceId) {
                    $warehouseEntities[$warehouseId] = $this->findWarehouse($warehouseId);
                }
            }
            foreach ($newEffects as $warehouseId => $effect) {
                if (!isset($warehouseEntities[$warehouseId])) {
                    $warehouseEntities[$warehouseId] = $this->findWarehouse($warehouseId);
                }
            }

            $stocks = [];
            foreach ($warehouseEntities as $warehouseId => $warehouseEntity) {
                $oldEffect = $oldEffects[$warehouseId] ?? 0;
                $newEffect = $newEffects[$warehouseId] ?? 0;
                if ($oldEffect === $newEffect) {
                    continue;
                }
                $stock = $this->getOrCreateStock($movement->getProduct(), $warehouseEntity);
                $this->applyStockDelta($stock, $newEffect - $oldEffect, 0, $movement->getProduct());
                $stocks[] = $stock;
            }

            $movement->changeDate($newDate);
            $movement->changeWarehouse($warehouse);
            $movement->changeQuantity($quantity);

            if (array_key_exists('unitCost', $fields)) {
                $unitCost = $fields['unitCost'];
                $movement->changeUnitCost($unitCost === null ? null : (int) $unitCost);
            }

            if (array_key_exists('transactionId', $fields)) {
                $transactionId = $fields['transactionId'] === null ? null : (int) $fields['transactionId'];
                if ($transactionId !== null) {
                    $this->findTransaction($transactionId);
                }

                $movement->changeTransaction($transactionId);
            }

            if (array_key_exists('documentId', $fields)) {
                $documentId = $fields['documentId'] === null ? null : (int) $fields['documentId'];
                $documentNumber = array_key_exists('documentNumber', $fields)
                    ? ($fields['documentNumber'] === null ? null : (string) $fields['documentNumber'])
                    : $movement->getDocumentNumber();
                $movement->changeDocument($documentId, $documentNumber);
            } elseif (array_key_exists('documentNumber', $fields)) {
                $movement->changeDocument(
                    $movement->getDocumentId(),
                    $fields['documentNumber'] === null ? null : (string) $fields['documentNumber'],
                );
            }

            if (array_key_exists('comment', $fields)) {
                $movement->changeComment($fields['comment'] === null ? null : (string) $fields['comment']);
            }

            $this->movementRepository->save($movement);
            foreach ($stocks as $stock) {
                $this->stockRepository->save($stock);
            }

            return $movement;
        });
    }

    public function delete(int $id): void
    {
        $this->database->transaction(function () use ($id): void {
            $movement = $this->findOrFail($id);
            $product = $movement->getProduct();
            $productId = $product->getId() ?? 0;
            $sourceId = $movement->getWarehouse()->getId() ?? 0;
            $this->movementRepository->lockPair($productId, $sourceId);
            $toWarehouseId = $movement->getToWarehouseId();
            if ($toWarehouseId !== null) {
                $this->movementRepository->lockPair($productId, $toWarehouseId);
            }

            $effects = self::effectMap(
                $movement->getTypeEnum(),
                $sourceId,
                $movement->getToWarehouseId(),
                $movement->getQuantity(),
            );

            // Удаление прихода обнуляет остаток на его дату, и расход, который его
            // покрывал, оказывается проведённым «в минус» — ищем нарушение по всем
            // датам, а не только по дате удаляемого движения.
            foreach ($effects as $warehouseId => $_effect) {
                $this->assertBalanceStaysNonNegative($movement, $warehouseId, null);
            }

            $stocks = [];
            foreach ($effects as $warehouseId => $effect) {
                $warehouse = $warehouseId === $sourceId
                    ? $movement->getWarehouse()
                    : $this->findWarehouse($warehouseId);
                $stock = $this->getOrCreateStock($product, $warehouse);
                $newQuantity = $stock->getQuantity() - $effect;

                if ($newQuantity < 0 || $newQuantity < $stock->getReserve()) {
                    throw StockMovementOutOfStockOnDateException::forDate(
                        $product->getName(),
                        $newQuantity,
                        (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d'),
                    );
                }

                $stock->changeQuantity($newQuantity);
                $stocks[] = $stock;
            }

            $this->movementRepository->delete($movement);
            foreach ($stocks as $stock) {
                $this->stockRepository->save($stock);
            }
        });
    }

    public function getBalance(
        int $productId,
        int $warehouseId,
        ?DateTimeImmutable $asOf = null,
    ): StockBalance {
        $product = $this->findProduct($productId);
        $warehouse = $this->findWarehouse($warehouseId);
        $stock = $this->stockRepository->findByProductWarehouse($productId, $warehouseId);

        $quantity = $asOf === null && $stock !== null
            ? $stock->getQuantity()
            : $this->movementRepository->findQuantity($productId, $warehouseId, $asOf);

        return new StockBalance(
            product: $product,
            warehouse: $warehouse,
            quantity: $quantity,
            reserve: $asOf === null && $stock !== null ? $stock->getReserve() : 0,
            minStock: $stock?->getMinStock() ?? $product->getMinStock(),
        );
    }

    public function listBalances(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array
    {
        if ($warehouseId !== null) {
            $this->findWarehouse($warehouseId);
        }

        $pairs = $this->movementRepository->findQuantityPairs($warehouseId, $asOf);

        $products = $this->productRepository->findByIds(
            array_values(array_unique(array_column($pairs, 'productId'))),
        );
        $warehouses = $this->warehouseRepository->findAll();

        $productMap = [];
        foreach ($products as $product) {
            $productMap[$product->getId() ?? 0] = $product;
        }

        $warehouseMap = [];
        foreach ($warehouses as $warehouse) {
            $warehouseMap[$warehouse->getId() ?? 0] = $warehouse;
        }

        $balanceStocks = [];
        foreach ($this->stockRepository->findAll() as $stock) {
            $balanceStocks[$stock->getProductId() . ':' . $stock->getWarehouseId()] = $stock;
        }

        $balances = [];
        foreach ($pairs as $pair) {
            // Движения ссылаются на товары и склады по FK, так что обе карточки
            // существуют; проверка защищает от гонки с удалением.
            if (!isset($productMap[$pair['productId']], $warehouseMap[$pair['warehouseId']])) {
                continue;
            }

            $stock = $asOf === null ? ($balanceStocks[$pair['productId'] . ':' . $pair['warehouseId']] ?? null) : null;
            $quantity = $stock !== null ? $stock->getQuantity() : $pair['quantity'];

            $balances[] = new StockBalance(
                product: $productMap[$pair['productId']],
                warehouse: $warehouseMap[$pair['warehouseId']],
                quantity: $quantity,
                reserve: $stock?->getReserve() ?? 0,
                minStock: $stock?->getMinStock() ?? $productMap[$pair['productId']]->getMinStock(),
            );
        }

        return $balances;
    }

    public function getValuation(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): InventoryValuation
    {
        $warehouse = $warehouseId === null ? null : $this->findWarehouse($warehouseId);
        $movements = $this->movementRepository->findForValuation($warehouseId, $asOf);

        $warehousesById = [];
        foreach ($this->warehouseRepository->findAll() as $item) {
            $id = $item->getId();
            if ($id !== null) {
                $warehousesById[$id] = $item;
            }
        }

        return $this->valuationCalculator->calculate(
            $movements,
            $warehouse,
            $asOf?->format('Y-m-d'),
            $warehousesById,
        );
    }

    /**
     * Остаток не должен уходить в минус ни на одну дату.
     *
     * @param int|null $newSignedQuantity знаковое количество движения в его
     *        будущем состоянии; null — движение удаляется.
     * @param DateTimeImmutable|null $newDate дата в будущем состоянии; null —
     *        дата самого движения.
     */
    private function assertBalanceStaysNonNegative(
        StockMovement $movement,
        int $warehouseId,
        ?int $newSignedQuantity,
        ?DateTimeImmutable $newDate = null,
    ): void {
        /** @var array<string, int> $byDate остаток по датам без текущего движения */
        $byDate = [];

        foreach ($this->movementRepository->findSignedQuantities(
            $movement->getProduct()->getId() ?? 0,
            $warehouseId,
        ) as $row) {
            if ($row['id'] === ($movement->getId() ?? 0)) {
                continue;
            }

            $byDate[$row['date']] = ($byDate[$row['date']] ?? 0) + $row['signedQuantity'];
        }

        if ($newSignedQuantity !== null) {
            $day = ($newDate ?? $movement->getDate())->format('Y-m-d');
            $byDate[$day] = ($byDate[$day] ?? 0) + $newSignedQuantity;
        }

        ksort($byDate);

        $running = 0;

        foreach ($byDate as $day => $quantity) {
            $running += $quantity;

            if ($running < 0) {
                throw StockMovementOutOfStockOnDateException::forDate(
                    $movement->getProduct()->getName(),
                    $running,
                    $day,
                );
            }
        }
    }

    private static function sourceEffect(StockMovementType $type, int $quantity): int
    {
        if ($type === StockMovementType::MOVE) {
            return -$quantity;
        }

        return self::signedEffect($type, $quantity);
    }

    private static function signedEffect(StockMovementType $type, int $quantity): int
    {
        if ($type->allowsNegativeQuantity()) {
            return $quantity;
        }

        return $type->sign() * $quantity;
    }

    /**
     * @return array<int, int> склад => изменение остатка
     */
    private static function effectMap(
        StockMovementType $type,
        int $sourceWarehouseId,
        ?int $toWarehouseId,
        int $quantity,
    ): array {
        if ($type === StockMovementType::MOVE) {
            $effects = [$sourceWarehouseId => -$quantity];
            if ($toWarehouseId !== null) {
                $effects[$toWarehouseId] = $quantity;
            }

            return $effects;
        }

        return [$sourceWarehouseId => self::signedEffect($type, $quantity)];
    }

    private function getOrCreateStock(Product $product, Warehouse $warehouse): Stock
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
            quantity: $quantity,
            reserve: 0,
            minStock: $product->getMinStock(),
        );
        $this->stockRepository->save($stock);

        return $stock;
    }

    private function applyStockDelta(
        Stock $stock,
        int $delta,
        int $releaseReserve = 0,
        ?Product $product = null,
    ): void {
        if ($delta === 0 && $releaseReserve === 0) {
            return;
        }

        $currentQuantity = $stock->getQuantity();
        $currentReserve = $stock->getReserve();
        $newQuantity = $currentQuantity + $delta;

        if ($newQuantity < 0) {
            throw InsufficientStockException::forProduct(
                $product?->getName() ?? 'product',
                -$delta,
                $currentQuantity,
            );
        }

        if ($delta < 0 && $releaseReserve <= 0 && $newQuantity < $currentReserve) {
            throw InsufficientStockException::forProduct(
                $product?->getName() ?? 'product',
                -$delta,
                $currentQuantity - $currentReserve,
            );
        }

        if ($releaseReserve > 0) {
            $newReserve = max(0, $currentReserve - min($currentReserve, $releaseReserve));
            if ($newReserve > $newQuantity) {
                throw InsufficientStockException::forProduct(
                    $product?->getName() ?? 'product',
                    -$delta,
                    $currentQuantity - $currentReserve,
                );
            }
            $stock->changeReserve($newReserve);
        }

        $stock->changeQuantity($newQuantity);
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

    private function findTransaction(int $id): \App\Module\Transaction\Domain\Entity\Transaction
    {
        $transaction = $this->transactionRepository->findById($id);

        if ($transaction === null) {
            throw TransactionNotFoundException::forId($id);
        }

        return $transaction;
    }
}
