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
    ): StockMovement {
        // FOR UPDATE по последнему движению пары сериализует параллельные
        // создания: проверка «остаток не уходит в минус» видит чужую запись.
        return $this->database->transaction(function () use ($productId, $warehouseId, $type, $quantity, $unitCost, $date, $transactionId): StockMovement {
            $this->movementRepository->lockPair($productId, $warehouseId);

            $product = $this->findProduct($productId);
            $warehouse = $this->findWarehouse($warehouseId);

            if ($unitCost !== null && $unitCost < 0) {
                throw new InvalidArgumentException('Unit cost must not be negative.');
            }

            // Нехватка остатка проверяется по остатку на дату движения: списание
            // задним числом не должно уводить остаток «на тот день» в минус.
            // Проверяются оба уменьшающих типа — расход и инвентаризация
            // (уменьшение факта тоже может выйти за пределы остатка).
            $signed = $type === StockMovementType::OUT ? -$quantity : $quantity;

            if ($signed < 0) {
                $available = $this->movementRepository->findQuantity($productId, $warehouseId, $date);

                if ($available + $signed < 0) {
                    throw InsufficientStockException::forProduct($product->getName(), -$signed, $available);
                }
            }

            if ($transactionId !== null) {
                $this->findTransaction($transactionId);
            }

            $movement = new StockMovement(
                product: $product,
                warehouse: $warehouse,
                type: $type,
                quantity: $quantity,
                date: $date,
                unitCost: $unitCost,
                transactionId: $transactionId,
            );

            $this->movementRepository->save($movement);

            return $movement;
        });
    }

    public function update(int $id, array $fields): StockMovement
    {
        return $this->database->transaction(function () use ($id, $fields): StockMovement {
            $movement = $this->findOrFail($id);
            $this->movementRepository->lockPair(
                $movement->getProduct()->getId() ?? 0,
                $movement->getWarehouse()->getId() ?? 0,
            );

            // Движение инвентаризации задано разницей: менять его нельзя — иначе
            // «фактический» остаток перестал бы сходиться с остатком по движениям.
            if ($movement->getTypeEnum() === StockMovementType::ADJUSTMENT) {
                throw new StockMovementNotEditableException();
            }

            $newDate = array_key_exists('date', $fields)
                ? new DateTimeImmutable((string) $fields['date'], new DateTimeZone('UTC'))
                : $movement->getDate();

            $warehouse = array_key_exists('warehouseId', $fields)
                ? $this->findWarehouse((int) $fields['warehouseId'])
                : $movement->getWarehouse();

            $quantity = array_key_exists('quantity', $fields)
                ? (int) $fields['quantity']
                : $movement->getQuantity();

            // Проверка нехватки: остаток на новую дату считается БЕЗ самого движения
            // (иначе оно учитывалось бы дважды), и к нему прибавляется новое значение.
            $movementId = $movement->getId() ?? 0;

            if ($movement->getTypeEnum() === StockMovementType::OUT) {
                $available = $this->movementRepository->findQuantity(
                    $movement->getProduct()->getId() ?? 0,
                    $warehouse->getId() ?? 0,
                    $newDate,
                    $movementId,
                );

                if ($available < $quantity) {
                    throw InsufficientStockException::forProduct(
                        $movement->getProduct()->getName(),
                        $quantity,
                        $available,
                    );
                }
            }

            // Проверка на дату движения выше не покрывает случай «остаток держался
            // более поздним расходом»: уменьшение прихода или перенос даты тоже
            // могут увести остаток в минус на последующих датах.
            $this->assertBalanceStaysNonNegative(
                $movement,
                $warehouse->getId() ?? 0,
                $movement->signedQuantityFor($quantity),
                $newDate,
            );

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

            $this->movementRepository->save($movement);

            return $movement;
        });
    }

    public function delete(int $id): void
    {
        $this->database->transaction(function () use ($id): void {
            $movement = $this->findOrFail($id);
            $this->movementRepository->lockPair(
                $movement->getProduct()->getId() ?? 0,
                $movement->getWarehouse()->getId() ?? 0,
            );

            // Удаление прихода обнуляет остаток на его дату, и расход, который его
            // покрывал, оказывается проведённым «в минус» — ищем нарушение по всем
            // датам, а не только по дате удаляемого движения.
            $this->assertBalanceStaysNonNegative($movement, $movement->getWarehouse()->getId() ?? 0, null);

            $this->movementRepository->delete($movement);
        });
    }

    public function getBalance(
        int $productId,
        int $warehouseId,
        ?DateTimeImmutable $asOf = null,
    ): StockBalance {
        $product = $this->findProduct($productId);
        $warehouse = $this->findWarehouse($warehouseId);

        return new StockBalance(
            product: $product,
            warehouse: $warehouse,
            quantity: $this->movementRepository->findQuantity($productId, $warehouseId, $asOf),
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

        $balances = [];
        foreach ($pairs as $pair) {
            // Движения ссылаются на товары и склады по FK, так что обе карточки
            // существуют; проверка защищает от гонки с удалением.
            if (!isset($productMap[$pair['productId']], $warehouseMap[$pair['warehouseId']])) {
                continue;
            }

            $balances[] = new StockBalance(
                product: $productMap[$pair['productId']],
                warehouse: $warehouseMap[$pair['warehouseId']],
                quantity: $pair['quantity'],
            );
        }

        return $balances;
    }

    public function getValuation(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): InventoryValuation
    {
        $warehouse = $warehouseId === null ? null : $this->findWarehouse($warehouseId);
        $movements = $this->movementRepository->findForValuation($warehouseId, $asOf);

        return $this->valuationCalculator->calculate(
            $movements,
            $warehouse,
            $asOf?->format('Y-m-d'),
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
