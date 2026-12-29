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
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\ProductHasMovementsException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\ProductSkuAlreadyExistsException;
use App\Module\Inventory\Domain\Repository\ProductFolderRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Enum\ProductTrackingType;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Service\InventoryServiceInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function is_array;
use function is_bool;

final class ProductService implements ProductServiceInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockMovementRepositoryInterface $movementRepository,
        private readonly ?ProductFolderRepositoryInterface $folderRepository = null,
        private readonly ?InventoryServiceInterface $inventoryService = null,
        private readonly ?DatabaseInterface $database = null,
        private readonly ?WarehouseRepositoryInterface $warehouseRepository = null,
        private readonly ?DocumentNumberingServiceInterface $numberingService = null,
    ) {
    }

    /**
     * Расширенный серверный поиск/фильтрация/сортировка товаров.
     *
     * Фильтры применяются к реальным полям товара и складским остаткам;
     * поиск разбивается на токены (AND), поддерживает ключевые слова статуса.
     *
     * @param array<string, mixed> $filters
     * @return PaginatedResult<Product>
     */
    public function filteredPage(array $filters, PaginationParams $params): PaginatedResult
    {
        $products = $this->productRepository->findAll();
        $stocks = $this->inventoryService?->listStock() ?? [];
        /** @var array<int, list<\App\Module\Inventory\Domain\ValueObject\StockBalance>> $byProduct */
        $byProduct = [];
        foreach ($stocks as $stock) {
            $pid = $stock->product->getId();
            if ($pid !== null) {
                $byProduct[$pid][] = $stock;
            }
        }

        $warehouseId = self::intOrNull($filters, 'warehouseId');
        $q = trim((string) ($filters['q'] ?? $filters['search'] ?? ''));
        $tokens = preg_split('/\s+/u', mb_strtolower($q)) ?: [];
        $tokens = array_values(array_filter($tokens, static fn (string $t): bool => $t !== ''));
        $statusFilter = isset($filters['status']) && in_array($filters['status'], ['active', 'archived'], true)
            ? $filters['status'] : null;
        $tokenStatus = null;
        $textTokens = [];
        foreach ($tokens as $token) {
            if (in_array($token, ['активен', 'активный', 'active'], true)) {
                $tokenStatus = 'active';
            } elseif (in_array($token, ['архив', 'архивный', 'archived'], true)) {
                $tokenStatus = 'archived';
            } else {
                $textTokens[] = $token;
            }
        }
        if ($tokenStatus !== null) {
            if ($statusFilter !== null && $statusFilter !== $tokenStatus) {
                return new PaginatedResult([], 0, $params->page, $params->perPage);
            }
            $statusFilter = $tokenStatus;
        }

        $filtered = [];
        foreach ($products as $product) {
            $pid = $product->getId();
            if ($pid === null) continue;
            $productStocks = $byProduct[$pid] ?? [];
            $qtyForWarehouse = 0;
            foreach ($productStocks as $sb) {
                if ($warehouseId === null || $sb->warehouse->getId() === $warehouseId) {
                    $qtyForWarehouse += $sb->quantity;
                }
            }
            $qty = $warehouseId === null ? array_sum(array_map(static fn ($sb): int => $sb->quantity, $productStocks)) : $qtyForWarehouse;

            if ($statusFilter === 'active' && !$product->isActive()) continue;
            if ($statusFilter === 'archived' && $product->isActive()) continue;
            if (self::boolOrNull($filters, 'inStock') === true && $qty <= 0) continue;
            if (self::boolOrNull($filters, 'inStock') === false && ($warehouseId !== null || $productStocks !== []) && $qty > 0) continue;
            if (self::boolOrNull($filters, 'inStock') === false && $productStocks === [] && $warehouseId === null) { /* no stock => not in stock */ }

            if (!self::matchText($product, self::stringOrNull($filters, 'sku'))) continue;
            if (!self::matchText($product, self::stringOrNull($filters, 'article'))) continue;
            if (!self::matchText($product, self::stringOrNull($filters, 'code'))) continue;
            $barcodeFilter = self::stringOrNull($filters, 'barcode');
            if ($barcodeFilter !== null) {
                $found = false;
                foreach ($product->getBarcodes() as $bc) {
                    if (mb_stripos($bc, $barcodeFilter) !== false) { $found = true; break; }
                }
                if (!$found) continue;
            }
            if ($textTokens !== []) {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $product->getSku(), $product->getName(), $product->getArticle(), $product->getCode(),
                    implode(' ', $product->getBarcodes()), $product->getUnit(),
                ], static fn (?string $v): bool => $v !== null && $v !== '')));
                $ok = true;
                foreach ($textTokens as $token) {
                    if (!str_contains($haystack, $token)) { $ok = false; break; }
                }
                if (!$ok) continue;
            }
            $qf = self::intOrNull($filters, 'quantityFrom');
            $qt = self::intOrNull($filters, 'quantityTo');
            if ($qf !== null && $qty < $qf) continue;
            if ($qt !== null && $qty > $qt) continue;
            $cf = self::intOrNull($filters, 'costFrom');
            $ct = self::intOrNull($filters, 'costTo');
            $cost = $product->getCostPriceOrNull();
            if ($cf !== null && ($cost === null || $cost < $cf)) continue;
            if ($ct !== null && ($cost === null || $cost > $ct)) continue;
            $sf = self::intOrNull($filters, 'saleFrom');
            $st = self::intOrNull($filters, 'saleTo');
            if ($sf !== null && $product->getSalePrice() < $sf) continue;
            if ($st !== null && $product->getSalePrice() > $st) continue;
            $vatEnabled = self::boolOrNull($filters, 'vatEnabled');
            if ($vatEnabled !== null && $product->isVatEnabled() !== $vatEnabled) continue;
            $vatRate = self::intOrNull($filters, 'vatRate');
            if ($vatRate !== null && $product->getVatRate() !== $vatRate) continue;
            $unit = self::stringOrNull($filters, 'unit');
            if ($unit !== null && $product->getUnit() !== $unit) continue;
            $tracking = self::stringOrNull($filters, 'trackingType');
            if ($tracking !== null && $product->getTrackingType() !== $tracking) continue;
            $folderId = self::intOrNull($filters, 'folderId');
            if ($folderId !== null && $product->getFolderId() !== $folderId) continue;
            $weighted = self::boolOrNull($filters, 'isWeighted');
            if ($weighted !== null && $product->isWeighted() !== $weighted) continue;
            $serial = self::boolOrNull($filters, 'isSerialTrackable');
            if ($serial !== null && $product->isSerialTrackable() !== $serial) continue;
            $writeOff = self::boolOrNull($filters, 'writeOffStock');
            if ($writeOff !== null && $product->isWriteOffStock() !== $writeOff) continue;
            $minState = self::stringOrNull($filters, 'minStockState');
            if ($minState !== null) {
                $min = $product->getMinStock();
                if ($minState === 'below' && ($min === null || $qty >= $min)) continue;
                if ($minState === 'above' && ($min === null || $qty <= $min)) continue;
            }
            $filtered[] = ['product' => $product, 'quantity' => $qty];
        }

        $sort = (string) ($filters['sort'] ?? '');
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? -1 : 1;
        $sorters = [
            'name' => static fn(array $a, array $b): int => strnatcasecmp($a['product']->getName(), $b['product']->getName()),
            'sku' => static fn(array $a, array $b): int => strnatcasecmp($a['product']->getSku(), $b['product']->getSku()),
            'quantity' => static fn(array $a, array $b): int => $a['quantity'] <=> $b['quantity'],
            'costPrice' => static fn(array $a, array $b): int => ($a['product']->getCostPriceOrNull() ?? -1) <=> ($b['product']->getCostPriceOrNull() ?? -1),
            'salePrice' => static fn(array $a, array $b): int => $a['product']->getSalePrice() <=> $b['product']->getSalePrice(),
            'vatRate' => static fn(array $a, array $b): int => ($a['product']->getVatRate() ?? -1) <=> ($b['product']->getVatRate() ?? -1),
            'isActive' => static fn(array $a, array $b): int => ((int) $a['product']->isActive()) <=> ((int) $b['product']->isActive()),
        ];
        if (isset($sorters[$sort])) {
            usort($filtered, static function (array $a, array $b) use ($sorters, $sort, $order): int {
                $cmp = $sorters[$sort]($a, $b);
                if ($cmp === 0) $cmp = $a['product']->getId() <=> $b['product']->getId();
                return $cmp * $order;
            });
        } else {
            usort($filtered, static fn(array $a, array $b): int => $a['product']->getId() <=> $b['product']->getId());
        }

        $total = count($filtered);
        $items = array_map(static fn(array $row): Product => $row['product'], array_slice($filtered, $params->offset(), $params->perPage));
        return new PaginatedResult($items, $total, $params->page, $params->perPage);
    }

    /** @return array{units: list<string>, folders: list<array{id:int,name:string}>, warehouses: list<array{id:int,name:string}>, trackingTypes: list<array{value:string,label:string}>} */
    public function filterOptions(): array
    {
        $units = [];
        foreach ($this->productRepository->findAll() as $product) {
            $units[$product->getUnit()] = true;
        }
        $unitList = array_keys($units);
        sort($unitList, SORT_NATURAL | SORT_FLAG_CASE);
        $folders = [];
        if ($this->folderRepository !== null) {
            foreach ($this->folderRepository->findAll() as $folder) {
                $id = $folder->getId();
                if ($id !== null) $folders[] = ['id' => $id, 'name' => $folder->getName()];
            }
        }
        $warehouses = [];
        if ($this->warehouseRepository !== null) {
            foreach ($this->warehouseRepository->findAll() as $warehouse) {
                $id = $warehouse->getId();
                if ($id !== null) $warehouses[] = ['id' => $id, 'name' => $warehouse->getName()];
            }
        }
        $tracking = [];
        foreach (ProductTrackingType::cases() as $case) {
            $tracking[] = ['value' => $case->value, 'label' => $case->label()];
        }
        return ['units' => $unitList, 'folders' => $folders, 'warehouses' => $warehouses, 'trackingTypes' => $tracking];
    }

    /** Следующий свободный SKU по шаблону нумерации, без расхода счётчика. */
    public function nextSku(): string
    {
        if ($this->numberingService === null) {
            return 'SKU-0001';
        }
        $date = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        for ($i = 0; $i < 10000; $i++) {
            $sku = $this->numberingService->preview(DocumentType::PRODUCT_SKU->value, $date, $i);
            if (!$this->productRepository->existsSku($sku)) {
                return $sku;
            }
        }
        return 'SKU-' . strtoupper(bin2hex(random_bytes(4)));
    }

    private static function matchText(Product $product, ?string $value): bool
    {
        if ($value === null) return true;
        $v = mb_strtolower($value);
        $hay = mb_strtolower(implode(' ', array_filter([
            $product->getSku(), $product->getName(), $product->getArticle(), $product->getCode(),
            implode(' ', $product->getBarcodes()),
        ], static fn (?string $x): bool => $x !== null && $x !== '')));
        return str_contains($hay, $v);
    }

    private static function stringOrNull(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data)) return null;
        $v = trim((string) $data[$key]);
        return $v === '' ? null : $v;
    }

    private static function intOrNull(array $data, string $key): ?int
    {
        if (!array_key_exists($key, $data) || $data[$key] === '' || $data[$key] === null) return null;
        return (int) $data[$key];
    }

    private static function boolOrNull(array $data, string $key): ?bool
    {
        if (!array_key_exists($key, $data) || $data[$key] === '' || $data[$key] === null) return null;
        $v = filter_var($data[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $v === null ? null : (bool) $v;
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
        ?int $costPrice,
        int $salePrice,
        ?int $vatRate,
        ?string $article = null,
        ?string $code = null,
        array $barcodes = [],
        bool $isWeighted = false,
        bool $isSerialTrackable = false,
        ?string $trackingType = null,
        bool $vatEnabled = true,
        ?int $folderId = null,
        array $salePrices = [],
        ?string $description = null,
        ?int $minStock = null,
        ?int $warehouseId = null,
        ?int $quantity = null,
        bool $writeOffStock = true,
    ): Product {
        // Проверка по нормализованному SKU (trim), как его сохранит сущность:
        // иначе " SKU " прошёл бы проверку и упал бы на уникальном индексе.
        $sku = trim($sku);

        if ($this->productRepository->existsSku($sku)) {
            throw ProductSkuAlreadyExistsException::forSku($sku);
        }

        if ($folderId !== null) {
            $this->assertFolderExists($folderId);
        }
        if ($quantity !== null && $quantity < 0) {
            throw new InvalidArgumentException('Quantity must not be negative.');
        }
        if ($quantity !== null && $quantity > 0) {
            if ($warehouseId === null || $warehouseId < 1) {
                throw new InvalidArgumentException('Warehouse ID is required when quantity is positive.');
            }
            if ($this->inventoryService === null) {
                throw new InvalidArgumentException('Inventory service is unavailable.');
            }
        }

        $product = new Product(
            sku: $sku,
            name: $name,
            unit: $unit,
            costPrice: $costPrice,
            salePrice: $salePrice,
            vatRate: $vatRate,
            article: $article,
            code: $code,
            barcodes: $barcodes,
            isWeighted: $isWeighted,
            isSerialTrackable: $isSerialTrackable,
            trackingType: $trackingType,
            vatEnabled: $vatEnabled,
            folderId: $folderId,
            salePrices: $salePrices,
            description: $description,
            minStock: $minStock,
            writeOffStock: $writeOffStock,
        );

        if ($quantity !== null && $quantity > 0 && $warehouseId !== null) {
            $operation = function () use ($product, $warehouseId, $quantity): Product {
                $this->productRepository->save($product);
                $productId = $product->getId();
                if ($productId === null) {
                    throw new InvalidArgumentException('Product must be persisted before stock initialization.');
                }
                $this->inventoryService?->createMovement(
                    $productId,
                    $warehouseId,
                    StockMovementType::ENTER,
                    $quantity,
                    null,
                    new DateTimeImmutable('today', new DateTimeZone('UTC')),
                    null,
                    null,
                    null,
                    null,
                    'Начальный остаток товара',
                );

                return $product;
            };

            return $this->database !== null ? $this->database->transaction($operation) : $operation();
        }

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

        $unit = array_key_exists('unit', $fields)
            ? $fields['unit']
            : (array_key_exists('uom', $fields) ? $fields['uom'] : null);

        $product->changeProfile(
            sku: array_key_exists('sku', $fields) ? (string) $fields['sku'] : null,
            name: array_key_exists('name', $fields) ? (string) $fields['name'] : null,
            unit: $unit === null ? null : (string) $unit,
        );

        if (array_key_exists('article', $fields)) {
            $product->changeArticle($fields['article'] === null ? null : (string) $fields['article']);
        }

        if (array_key_exists('code', $fields)) {
            $product->changeCode($fields['code'] === null ? null : (string) $fields['code']);
        }

        if (array_key_exists('barcodes', $fields)) {
            if (!is_array($fields['barcodes'])) {
                throw new InvalidArgumentException('Barcodes must be an array.');
            }
            $product->changeBarcodes($fields['barcodes']);
        }

        if (array_key_exists('isWeighted', $fields)) {
            $product->changeWeighted((bool) $fields['isWeighted']);
        }

        if (array_key_exists('isSerialTrackable', $fields)) {
            $product->changeSerialTrackable((bool) $fields['isSerialTrackable']);
        }

        if (array_key_exists('trackingType', $fields)) {
            $trackingType = $fields['trackingType'];
            $product->changeTrackingType(
                $trackingType === null || $trackingType === '' ? null : (string) $trackingType,
            );
        }

        if (array_key_exists('vatEnabled', $fields)) {
            $product->changeVatEnabled((bool) $fields['vatEnabled']);
        }

        if (array_key_exists('folderId', $fields)) {
            $folderId = $fields['folderId'];
            $folderId = $folderId === null || $folderId === '' ? null : (int) $folderId;
            if ($folderId !== null) {
                $this->assertFolderExists($folderId);
            }
            $product->changeFolderId($folderId);
        }

        if (array_key_exists('salePrices', $fields)) {
            if (!is_array($fields['salePrices'])) {
                throw new InvalidArgumentException('Sale prices must be an array.');
            }
            $product->changeSalePrices($fields['salePrices']);
        }

        if (array_key_exists('description', $fields)) {
            $product->changeDescription($fields['description'] === null ? null : (string) $fields['description']);
        }

        if (array_key_exists('minStock', $fields)) {
            $minStock = $fields['minStock'];
            $product->changeMinStock($minStock === null || $minStock === '' ? null : (int) $minStock);
        }

        // Поля, где null — осмысленное значение (сброс ставки НДС), меняются
        // по наличию ключа: array_key_exists, а не isset (isset на null = false).
        if (array_key_exists('costPrice', $fields)) {
            $costPrice = $fields['costPrice'];
            $product->changeCostPrice(
                $costPrice === null || $costPrice === '' ? null : (int) $costPrice,
            );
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

        if (array_key_exists('writeOffStock', $fields)) {
            $product->changeWriteOffStock((bool) $fields['writeOffStock']);
        }

        $quantity = null;
        $warehouseId = null;
        if (array_key_exists('quantity', $fields) && $fields['quantity'] !== null && $fields['quantity'] !== '') {
            $quantity = (int) $fields['quantity'];
            if ($quantity < 0) {
                throw new InvalidArgumentException('Quantity must not be negative.');
            }
            $warehouseRaw = $fields['warehouseId'] ?? null;
            if ($warehouseRaw === null || $warehouseRaw === '') {
                throw new InvalidArgumentException('Warehouse ID is required to update quantity.');
            }
            $warehouseId = (int) $warehouseRaw;
            if ($warehouseId < 1) {
                throw new InvalidArgumentException('Warehouse ID must be positive.');
            }
            if ($this->inventoryService === null) {
                throw new InvalidArgumentException('Inventory service is unavailable.');
            }
        }

        $operation = function () use ($product, $quantity, $warehouseId): Product {
            $this->productRepository->save($product);
            if ($quantity !== null && $warehouseId !== null) {
                $productId = $product->getId();
                if ($productId === null) {
                    throw new InvalidArgumentException('Product must be persisted before stock update.');
                }
                $current = $this->inventoryService?->getStock($productId, $warehouseId)->quantity ?? 0;
                $delta = $quantity - $current;
                if ($delta !== 0) {
                    $this->inventoryService?->createMovement(
                        $productId,
                        $warehouseId,
                        StockMovementType::INVENTORY,
                        $delta,
                        null,
                        new DateTimeImmutable('today', new DateTimeZone('UTC')),
                        null,
                        null,
                        null,
                        null,
                        'Корректировка из карточки товара',
                    );
                }
            }

            return $product;
        };

        if ($quantity !== null && $this->database !== null) {
            return $this->database->transaction($operation);
        }

        return $operation();
    }

    public function hasMovements(int $id): bool
    {
        return $this->movementRepository->hasAny($id);
    }

    private function assertFolderExists(int $folderId): void
    {
        if ($this->folderRepository !== null && $this->folderRepository->findById($folderId) === null) {
            throw new InvalidArgumentException('Folder not found.');
        }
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
