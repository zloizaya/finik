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

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealItem;
use App\Module\Deal\Domain\Enum\DealItemSource;
use App\Module\Deal\Domain\Exception\DealItemNotFoundException;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealItemServiceInterface;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Shared\Domain\Quantity\Quantity;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;

use function array_key_exists;
use function trim;

final readonly class DealItemService implements DealItemServiceInterface
{
    public function __construct(
        private DealRepositoryInterface $deals,
        private DealItemRepositoryInterface $items,
        private DatabaseInterface $database,
        private AuditServiceInterface $audit,
        private ?ProductRepositoryInterface $products = null,
    ) {
    }

    public function list(int $dealId): array
    {
        $this->requireDeal($dealId);

        return $this->items->findByDeal($dealId);
    }

    public function add(int $dealId, array $data, ?int $actorId = null): DealItem
    {
        $this->assertItemsEditable($this->requireDeal($dealId));

        $sortOrder = isset($data['sortOrder']) ? (int) $data['sortOrder'] : ($this->items->maxSortOrder($dealId) + 10);
        $item = $this->makeItem($dealId, $data, $sortOrder);

        $this->database->transaction(function () use ($dealId, $item, $actorId): void {
            $this->items->save($item);
            $this->recalculateDeal($dealId);
            $this->audit->log('deal', (string) $dealId, AuditAction::Update, $actorId, [
                'itemAdded' => $item->getName(),
            ]);
        });

        return $item;
    }

    public function update(int $dealId, int $itemId, array $data, ?int $actorId = null): DealItem
    {
        $this->assertItemsEditable($this->requireDeal($dealId));
        $item = $this->requireItem($dealId, $itemId);

        if (array_key_exists('name', $data)) {
            $item->changeName((string) $data['name']);
        }
        if (array_key_exists('quantity', $data)) {
            $item->changeQuantity((string) $data['quantity']);
        }
        if (array_key_exists('price', $data)) {
            $item->changePrice((int) $data['price']);
        }
        if (array_key_exists('unit', $data)) {
            $item->changeUnit((string) $data['unit']);
        }
        if (array_key_exists('vatRate', $data)) {
            $item->changeVatRate($data['vatRate'] === null ? null : (int) $data['vatRate']);
        }
        if (array_key_exists('discountPercent', $data)) {
            $item->changeDiscountPercent((int) ($data['discountPercent'] ?? 0));
        }
        if (array_key_exists('productId', $data)) {
            $productId = $data['productId'] === null ? null : (int) $data['productId'];
            $this->requireProductOrNull($productId);
            $item->changeProductId($productId);
        }
        if (array_key_exists('sortOrder', $data)) {
            $item->changeSortOrder((int) $data['sortOrder']);
        }

        $this->assertStockQuantity($item->getProductId(), $item->getQuantity());

        $this->database->transaction(function () use ($dealId, $item, $actorId): void {
            $this->items->save($item);
            $this->recalculateDeal($dealId);
            $this->audit->log('deal', (string) $dealId, AuditAction::Update, $actorId, [
                'itemUpdated' => $item->getName(),
            ]);
        });

        return $item;
    }

    public function delete(int $dealId, int $itemId, ?int $actorId = null): void
    {
        $this->assertItemsEditable($this->requireDeal($dealId));
        $item = $this->requireItem($dealId, $itemId);
        $name = $item->getName();

        $this->database->transaction(function () use ($dealId, $item, $name, $actorId): void {
            $this->items->delete($item);
            $this->recalculateDeal($dealId);
            $this->audit->log('deal', (string) $dealId, AuditAction::Update, $actorId, [
                'itemDeleted' => $name,
            ]);
        });
    }

    public function replace(int $dealId, array $items, ?int $actorId = null): array
    {
        $this->assertItemsEditable($this->requireDeal($dealId));

        $entities = [];
        foreach ($items as $index => $data) {
            $sortOrder = isset($data['sortOrder']) ? (int) $data['sortOrder'] : ($index * 10);
            $entities[] = $this->makeItem($dealId, $data, $sortOrder);
        }

        $this->database->transaction(function () use ($dealId, $entities, $actorId): void {
            $this->items->deleteByDeal($dealId);
            foreach ($entities as $entity) {
                $this->items->save($entity);
            }
            $this->recalculateDeal($dealId);
            $this->audit->log('deal', (string) $dealId, AuditAction::Update, $actorId, [
                'itemsReplaced' => count($entities),
            ]);
        });

        return $entities;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function makeItem(int $dealId, array $data, int $sortOrder): DealItem
    {
        $productId = $data['productId'] ?? null;
        $productId = $productId === null ? null : (int) $productId;
        $product = $this->requireProductOrNull($productId);

        $unit = $data['unit'] ?? null;
        if ($unit === null || trim((string) $unit) === '') {
            $unit = $product?->getUom() ?? 'шт';
        }

        $vatRate = $data['vatRate'] ?? null;
        if (!array_key_exists('vatRate', $data) && $product !== null) {
            $vatRate = $product->isVatEnabled() ? $product->getVatRate() : null;
        }
        $externalId = $data['externalId'] ?? null;
        $source = $data['source'] ?? null;
        $quantity = (string) $data['quantity'];
        $this->assertStockQuantity($productId, $quantity);

        return new DealItem(
            dealId: $dealId,
            name: (string) $data['name'],
            quantity: $quantity,
            price: (int) $data['price'],
            productId: $productId,
            unit: (string) $unit,
            vatRate: $vatRate === null ? null : (int) $vatRate,
            sortOrder: $sortOrder,
            source: $source instanceof DealItemSource ? $source : DealItemSource::Manual,
            externalId: $externalId === null ? null : (string) $externalId,
            discountPercent: (int) ($data['discountPercent'] ?? 0),
        );
    }

    private function requireProductOrNull(?int $productId): ?Product
    {
        if ($productId === null) {
            return null;
        }
        if ($this->products === null) {
            return null;
        }
        $product = $this->products->findById($productId);
        if ($product === null) {
            throw new InvalidArgumentException('Product not found.');
        }

        return $product;
    }

    public function import(int $dealId, array $items, bool $syncAmounts = false, ?int $actorId = null): int
    {
        $this->assertItemsEditable($this->requireDeal($dealId));
        $count = 0;

        $this->database->transaction(function () use ($dealId, $items, $syncAmounts, $actorId, &$count): void {
            foreach ($items as $index => $data) {
                $externalId = isset($data['externalId']) ? (string) $data['externalId'] : null;
                $existing = $externalId === null
                    ? null
                    : ($this->items->findByExternalId($dealId, $externalId)[0] ?? null);

                if ($existing === null) {
                    $entity = $this->makeItem($dealId, $data, $index * 10);
                    $this->items->save($entity);
                    ++$count;
                    continue;
                }

                $existing->changeName((string) $data['name']);
                $existing->changeQuantity((string) $data['quantity']);
                $this->assertStockQuantity($existing->getProductId(), $existing->getQuantity());
                $existing->changePrice((int) $data['price']);
                if (isset($data['unit'])) {
                    $existing->changeUnit((string) $data['unit']);
                }
                if (array_key_exists('vatRate', $data)) {
                    $existing->changeVatRate($data['vatRate'] === null ? null : (int) $data['vatRate']);
                }
                if (array_key_exists('discountPercent', $data)) {
                    $existing->changeDiscountPercent((int) ($data['discountPercent'] ?? 0));
                }
                $this->items->save($existing);
                ++$count;
            }

            if ($syncAmounts) {
                $this->recalculateDeal($dealId);
            }
            $this->audit->log('deal', (string) $dealId, AuditAction::Update, $actorId, [
                'itemsImported' => $count,
            ]);
        });

        return $count;
    }

    private function recalculateDeal(int $dealId): void
    {
        $items = $this->items->findByDeal($dealId);
        if ($items === []) {
            return;
        }

        $total = 0;
        foreach ($items as $item) {
            $total += $item->getAmount();
        }

        $deal = $this->deals->findById($dealId)
            ?? throw DealNotFoundException::forId($dealId);
        $deal->changeAmount($total);
        $this->deals->save($deal);
    }

    private function requireDeal(int $dealId): Deal
    {
        $deal = $this->deals->findById($dealId);
        if ($deal === null) {
            throw DealNotFoundException::forId($dealId);
        }

        return $deal;
    }

    private function assertItemsEditable(Deal $deal): void
    {
        if ($deal->getStockWrittenOffAt() !== null) {
            throw new InvalidArgumentException('Cannot change items of a realized deal.');
        }
    }

    private function assertStockQuantity(?int $productId, string $quantity): void
    {
        if ($productId === null) {
            return;
        }
        $product = $this->products?->findById($productId);
        if ($product !== null && !$product->isWriteOffStock()) {
            return;
        }
        $parsed = Quantity::fromString($quantity);
        if ($parsed->toScaled() % 10000 !== 0) {
            throw new InvalidArgumentException('Stock-tracked product quantity must be a positive integer.');
        }
    }

    private function requireItem(int $dealId, int $itemId): DealItem
    {
        $item = $this->items->findById($itemId);
        if ($item === null || $item->getDealId() !== $dealId) {
            throw DealItemNotFoundException::forId($itemId);
        }

        return $item;
    }
}
