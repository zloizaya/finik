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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Module\Inventory\Domain\Entity\StockReceiptItem;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockReceiptNotFoundException;
use App\Module\Inventory\Domain\Exception\StockReceiptNotEditableException;
use App\Module\Inventory\Domain\Exception\StockReceiptNumberConflictException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\StockReceiptServiceInterface;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\Domain\Money\Rounding;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function array_values;
use function count;
use function ctype_digit;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function mb_strlen;
use function trim;

final readonly class StockReceiptService implements StockReceiptServiceInterface
{
    private const AUDIT_ENTITY = 'stock-receipt';

    public function __construct(
        private StockReceiptRepositoryInterface $receipts,
        private StockReceiptItemRepositoryInterface $items,
        private ProductRepositoryInterface $products,
        private WarehouseRepositoryInterface $warehouses,
        private CounterpartyRepositoryInterface $counterparties,
        private StockServiceInterface $stockService,
        private DocumentNumberingServiceInterface $numbering,
        private AuditServiceInterface $audit,
        private DatabaseInterface $database,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        return $this->receipts->findPage($params, $status, $warehouseId, $dateFrom, $dateTo, $q, $sort, $order);
    }

    public function findAll(
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): array {
        return $this->receipts->findAll($status, $warehouseId, $dateFrom, $dateTo, $q, $sort, $order);
    }

    public function findById(int $id): ?StockReceipt
    {
        return $this->receipts->findById($id);
    }

    public function findOrFail(int $id): StockReceipt
    {
        $receipt = $this->receipts->findById($id);
        if ($receipt === null) {
            throw StockReceiptNotFoundException::forId($id);
        }

        return $receipt;
    }

    public function findItems(int $receiptId): array
    {
        return $this->items->findByReceipt($receiptId);
    }

    public function createDraft(array $data, int $actorId): StockReceipt
    {
        if ($actorId < 1) {
            throw new InvalidArgumentException('Не указан пользователь, создающий приёмку.');
        }

        return $this->database->transaction(function () use ($data, $actorId): StockReceipt {
            $date = isset($data['date']) && $data['date'] !== ''
                ? $this->parseDate($data['date'])
                : new DateTimeImmutable('today', new DateTimeZone('UTC'));
            $warehouseId = $this->requirePositiveInt($data['warehouseId'] ?? null, 'Склад');
            $this->assertWarehouseExists($warehouseId);
            $counterpartyId = $this->nullablePositiveInt($data['counterpartyId'] ?? null, 'Контрагент');
            if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
                throw CounterpartyNotFoundException::forId($counterpartyId);
            }
            $comment = $this->normalizeComment($data['comment'] ?? null);
            $rawItems = $data['items'] ?? null;
            if (!is_array($rawItems) || $rawItems === []) {
                throw new InvalidArgumentException('Приёмка должна содержать хотя бы одну позицию.');
            }
            $resolved = $this->resolveItems($rawItems);
            $totals = $this->calculateTotals($resolved);

            $number = $this->normalizeNullableString($data['number'] ?? null);
            if ($number === null) {
                $number = $this->generateNumber($date);
            } else {
                $number = StockReceipt::assertNumber($number);
                if ($this->receipts->existsNumber($number)) {
                    throw StockReceiptNumberConflictException::forNumber($number);
                }
            }

            $idempotencyKey = $this->normalizeNullableString($data['idempotencyKey'] ?? null);
            $receipt = new StockReceipt(
                number: $number,
                date: $date,
                warehouseId: $warehouseId,
                counterpartyId: $counterpartyId,
                comment: $comment,
                createdById: $actorId,
                idempotencyKey: $idempotencyKey,
            );
            $receipt->applyTotals($totals['quantity'], $totals['amount'], $totals['vat']);
            $this->receipts->save($receipt);

            $receiptId = (int) $receipt->getId();
            $built = $this->buildItems($receiptId, $resolved);
            $this->items->saveAll($built);

            $this->audit->log(
                self::AUDIT_ENTITY,
                (string) $receiptId,
                AuditAction::Create,
                $actorId,
                [
                    'action' => 'stock-receipt.create',
                    'number' => $receipt->getNumber(),
                    'items' => array_map(fn(StockReceiptItem $item): array => $this->itemPayload($item), $built),
                    'totals' => $totals,
                    'actor' => $actorId,
                    'actorId' => $actorId,
                ],
            );

            return $receipt;
        });
    }

    public function updateDraft(int $id, array $data): StockReceipt
    {
        return $this->database->transaction(function () use ($id, $data): StockReceipt {
            $receipt = $this->receipts->lockById($id);
            if ($receipt === null) {
                throw StockReceiptNotFoundException::forId($id);
            }
            $receipt->assertDraft();

            $number = $receipt->getNumber();
            if (array_key_exists('number', $data)) {
                $rawNumber = $this->normalizeNullableString($data['number']);
                if ($rawNumber === null) {
                    $number = $this->generateNumber($receipt->getDate());
                } else {
                    $number = StockReceipt::assertNumber($rawNumber);
                    if ($this->receipts->existsNumber($number, $id)) {
                        throw StockReceiptNumberConflictException::forNumber($number);
                    }
                }
            }

            $date = array_key_exists('date', $data)
                ? $this->parseDate($data['date'])
                : $receipt->getDate();
            $warehouseId = array_key_exists('warehouseId', $data)
                ? $this->requirePositiveInt($data['warehouseId'], 'Склад')
                : $receipt->getWarehouseId();
            $this->assertWarehouseExists($warehouseId);

            $counterpartyId = array_key_exists('counterpartyId', $data)
                ? $this->nullablePositiveInt($data['counterpartyId'], 'Контрагент')
                : $receipt->getCounterpartyId();
            if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
                throw CounterpartyNotFoundException::forId($counterpartyId);
            }

            $comment = array_key_exists('comment', $data)
                ? $this->normalizeComment($data['comment'])
                : $receipt->getComment();

            $receipt->changeDetails($number, $date, $warehouseId, $counterpartyId, $comment);

            $built = [];
            if (array_key_exists('items', $data)) {
                $rawItems = $data['items'];
                if (!is_array($rawItems) || $rawItems === []) {
                    throw new InvalidArgumentException('Приёмка должна содержать хотя бы одну позицию.');
                }
                $resolved = $this->resolveItems($rawItems);
                $totals = $this->calculateTotals($resolved);
                $built = $this->buildItems($id, $resolved);
                $this->items->deleteByReceipt($id);
                $this->items->saveAll($built);
                $receipt->applyTotals($totals['quantity'], $totals['amount'], $totals['vat']);
            }

            $this->receipts->save($receipt);
            $items = $built !== [] ? $built : $this->items->findByReceipt($id);
            $actorId = $this->currentUser->get() ?? $receipt->getCreatedById();
            $this->audit->log(
                self::AUDIT_ENTITY,
                (string) $id,
                AuditAction::Update,
                $actorId,
                [
                    'action' => 'stock-receipt.update',
                    'number' => $receipt->getNumber(),
                    'items' => array_map(fn(StockReceiptItem $item): array => $this->itemPayload($item), $items),
                    'totals' => $this->totalsPayload($receipt),
                    'actor' => $actorId,
                    'actorId' => $actorId,
                ],
            );

            return $receipt;
        });
    }

    public function deleteDraft(int $id): void
    {
        $this->database->transaction(function () use ($id): void {
            $receipt = $this->receipts->lockById($id);
            if ($receipt === null) {
                throw StockReceiptNotFoundException::forId($id);
            }
            $receipt->assertDraft();
            $items = $this->items->findByReceipt($id);
            $actorId = $this->currentUser->get() ?? $receipt->getCreatedById();
            $snapshot = [
                'action' => 'stock-receipt.delete',
                'number' => $receipt->getNumber(),
                'items' => array_map(fn(StockReceiptItem $item): array => $this->itemPayload($item), $items),
                'totals' => $this->totalsPayload($receipt),
                'actor' => $actorId,
                'actorId' => $actorId,
            ];

            $this->items->deleteByReceipt($id);
            $this->receipts->delete($receipt);
            $this->audit->log(self::AUDIT_ENTITY, (string) $id, AuditAction::Delete, $actorId, $snapshot);
        });
    }

    public function post(int $id, int $actorId): StockReceipt
    {
        return $this->database->transaction(function () use ($id, $actorId): StockReceipt {
            $receipt = $this->receipts->lockById($id);
            if ($receipt === null) {
                throw StockReceiptNotFoundException::forId($id);
            }
            if ($receipt->isPosted()) {
                return $receipt;
            }
            $receipt->assertDraft();
            if ($actorId < 1) {
                throw new InvalidArgumentException('Не указан пользователь, проводящий приёмку.');
            }

            $warehouseId = $receipt->getWarehouseId();
            $this->assertWarehouseExists($warehouseId);
            $counterpartyId = $receipt->getCounterpartyId();
            if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
                throw CounterpartyNotFoundException::forId($counterpartyId);
            }

            $items = $this->items->findByReceipt($id);
            if ($items === []) {
                throw new InvalidArgumentException('Приёмка должна содержать хотя бы одну позицию.');
            }

            $totalQuantity = 0;
            $totalAmount = 0;
            $totalVat = 0;
            foreach ($items as $item) {
                $productId = $item->getProductId();
                if ($productId === null) {
                    throw new InvalidArgumentException('В позиции приёмки не указан товар.');
                }
                if ($this->products->findById($productId) === null) {
                    throw ProductNotFoundException::forId($productId);
                }
                StockReceiptItem::assertQuantity($item->getQuantity());
                StockReceiptItem::assertUnitCost($item->getUnitCost());
                StockReceiptItem::assertVatRate($item->getVatRate());
                $totalQuantity += $item->getQuantity();
                $totalAmount += $item->getAmount();
                $totalVat += $item->getVatAmount();
            }

            $receipt->applyTotals($totalQuantity, $totalAmount, $totalVat);

            $movementIds = [];
            $receiptNumber = $receipt->getNumber();
            foreach ($items as $item) {
                $movement = $this->stockService->create(
                    productId: (int) $item->getProductId(),
                    warehouseId: $warehouseId,
                    type: StockMovementType::IN,
                    quantity: $item->getQuantity(),
                    unitCost: $item->getUnitCost(),
                    date: $receipt->getDate(),
                    transactionId: null,
                    toWarehouseId: null,
                    // document_id ссылается на documents (документооборот);
                    // приёмка хранится в отдельной колонке stock_receipt_id.
                    documentId: null,
                    documentNumber: $receiptNumber,
                    comment: 'Приёмка №' . $receiptNumber,
                    dealId: null,
                    stockReceiptId: $id,
                );
                $movementId = $movement->getId();
                if ($movementId !== null) {
                    $movementIds[] = $movementId;
                }
            }

            $receipt->markPosted($actorId, new DateTimeImmutable());
            $this->receipts->save($receipt);

            $this->audit->log(
                self::AUDIT_ENTITY,
                (string) $id,
                AuditAction::Update,
                $actorId,
                [
                    'action' => 'stock-receipt.post',
                    'number' => $receiptNumber,
                    'items' => array_map(fn(StockReceiptItem $item): array => $this->itemPayload($item), $items),
                    'totals' => $this->totalsPayload($receipt),
                    'movementIds' => $movementIds,
                    'actor' => $actorId,
                    'actorId' => $actorId,
                    'status' => ['old' => StockReceipt::STATUS_DRAFT, 'new' => StockReceipt::STATUS_POSTED],
                ],
            );

            return $receipt;
        });
    }

    public function previewNextNumber(?DateTimeImmutable $date = null): string
    {
        $date ??= new DateTimeImmutable('today', new DateTimeZone('UTC'));

        return $this->numbering->preview(DocumentType::STOCK_RECEIPT->value, $date);
    }

    /**
     * @return list<array{
     *     productId: int,
     *     sku: string,
     *     name: string,
     *     unit: string,
     *     quantity: int,
     *     unitCost: int,
     *     vatRate: ?int,
     *     series: ?string,
     *     expiresAt: ?DateTimeImmutable
     * }>
     */
    private function resolveItems(array $rawItems): array
    {
        if (count($rawItems) > 200) {
            throw new InvalidArgumentException('В приёмке не может быть больше 200 позиций.');
        }

        $resolved = [];
        foreach (array_values($rawItems) as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Некорректная позиция приёмки.');
            }
            $productId = $this->requirePositiveInt($row['productId'] ?? null, 'Товар');
            $product = $this->products->findById($productId);
            if ($product === null) {
                throw ProductNotFoundException::forId($productId);
            }
            $quantity = $this->requireInt($row['quantity'] ?? null, 'Количество товара');
            $quantity = StockReceiptItem::assertQuantity($quantity);

            $unitCost = null;
            if (array_key_exists('unitCost', $row) && $row['unitCost'] !== null && $row['unitCost'] !== '') {
                $unitCost = $this->requireInt($row['unitCost'], 'Себестоимость');
            }
            $unitCost = StockReceiptItem::assertUnitCost($unitCost ?? $product->getCostPriceOrNull() ?? 0);

            $vatRate = $product->getVatRate();
            if (array_key_exists('vatRate', $row)) {
                if ($row['vatRate'] === null || $row['vatRate'] === '') {
                    $vatRate = null;
                } else {
                    $vatRate = StockReceiptItem::assertVatRate(
                        $this->requireInt($row['vatRate'], 'Ставка НДС'),
                    );
                }
            }

            $series = $this->normalizeNullableString($row['series'] ?? null);
            if ($series !== null && mb_strlen($series) > 128) {
                throw new InvalidArgumentException('Серия не должна превышать 128 символов.');
            }
            $expiresAt = $this->nullableDate($row['expiresAt'] ?? null);

            $resolved[] = [
                'productId' => $productId,
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'unit' => $product->getUnit(),
                'quantity' => $quantity,
                'unitCost' => $unitCost,
                'vatRate' => $vatRate,
                'series' => $series,
                'expiresAt' => $expiresAt,
            ];
        }

        return $resolved;
    }

    /**
     * @param list<array{
     *     productId: int,
     *     sku: string,
     *     name: string,
     *     unit: string,
     *     quantity: int,
     *     unitCost: int,
     *     vatRate: ?int,
     *     series: ?string,
     *     expiresAt: ?DateTimeImmutable
     * }> $resolved
     * @return array{quantity: int, amount: int, vat: int}
     */
    private function calculateTotals(array $resolved): array
    {
        $quantity = 0;
        $amount = 0;
        $vat = 0;
        foreach ($resolved as $row) {
            $lineAmount = $row['quantity'] * $row['unitCost'];
            $quantity += $row['quantity'];
            $amount += $lineAmount;
            $vat += Rounding::percentOf($lineAmount, $row['vatRate'] ?? 0);
        }

        return ['quantity' => $quantity, 'amount' => $amount, 'vat' => $vat];
    }

    /**
     * @param list<array{
     *     productId: int,
     *     sku: string,
     *     name: string,
     *     unit: string,
     *     quantity: int,
     *     unitCost: int,
     *     vatRate: ?int,
     *     series: ?string,
     *     expiresAt: ?DateTimeImmutable
     * }> $resolved
     * @return list<StockReceiptItem>
     */
    private function buildItems(int $receiptId, array $resolved): array
    {
        $items = [];
        $position = 1;
        foreach ($resolved as $row) {
            $items[] = new StockReceiptItem(
                receiptId: $receiptId,
                productId: $row['productId'],
                sku: $row['sku'],
                name: $row['name'],
                unit: $row['unit'],
                quantity: $row['quantity'],
                unitCost: $row['unitCost'],
                vatRate: $row['vatRate'],
                series: $row['series'],
                expiresAt: $row['expiresAt'],
                position: $position++,
            );
        }

        return $items;
    }

    private function generateNumber(DateTimeImmutable $date): string
    {
        $candidate = '';
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $candidate = $this->numbering->generate(DocumentType::STOCK_RECEIPT->value, $date);
            if (!$this->receipts->existsNumber($candidate)) {
                return $candidate;
            }
        }

        throw StockReceiptNumberConflictException::forNumber($candidate);
    }

    private function assertWarehouseExists(int $warehouseId): void
    {
        if ($this->warehouses->findById($warehouseId) === null) {
            throw WarehouseNotFoundException::forId($warehouseId);
        }
    }

    private function parseDate(mixed $value): DateTimeImmutable
    {
        if ($value === null || $value === '') {
            throw new InvalidArgumentException('Укажите дату приёмки.');
        }
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Дата приёмки должна быть в формате ГГГГ-ММ-ДД.');
        }
        $raw = trim($value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new InvalidArgumentException('Дата приёмки должна быть в формате ГГГГ-ММ-ДД.');
        }

        return $date;
    }

    private function nullableDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Срок годности должен быть в формате ГГГГ-ММ-ДД.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value), new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new InvalidArgumentException('Срок годности должен быть в формате ГГГГ-ММ-ДД.');
        }

        return $date;
    }

    private function normalizeComment(mixed $value): ?string
    {
        $comment = $this->normalizeNullableString($value);
        if ($comment !== null && mb_strlen($comment) > 5000) {
            throw new InvalidArgumentException('Комментарий не должен превышать 5000 символов.');
        }

        return $comment;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function requirePositiveInt(mixed $value, string $field): int
    {
        $int = $this->requireInt($value, $field);
        if ($int < 1) {
            throw new InvalidArgumentException($field . ' должен быть положительным.');
        }

        return $int;
    }

    private function nullablePositiveInt(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->requirePositiveInt($value, $field);
    }

    private function requireInt(mixed $value, string $field): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value !== '' && preg_match('/^-?\d+$/', $value) === 1) {
                return (int) $value;
            }
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        throw new InvalidArgumentException($field . ' должно быть целым числом.');
    }

    /**
     * @return array<string, mixed>
     */
    private function itemPayload(StockReceiptItem $item): array
    {
        return [
            'productId' => $item->getProductId(),
            'sku' => $item->getSku(),
            'name' => $item->getName(),
            'unit' => $item->getUnit(),
            'quantity' => $item->getQuantity(),
            'unitCost' => $item->getUnitCost(),
            'vatRate' => $item->getVatRate(),
            'amount' => $item->getAmount(),
            'vatAmount' => $item->getVatAmount(),
            'series' => $item->getSeries(),
            'expiresAt' => $item->getExpiresAt()?->format('Y-m-d'),
        ];
    }

    /**
     * @return array{quantity: int, amount: int, vat: int}
     */
    private function totalsPayload(StockReceipt $receipt): array
    {
        return [
            'quantity' => $receipt->getTotalQuantity(),
            'amount' => $receipt->getTotalAmount(),
            'vat' => $receipt->getTotalVat(),
        ];
    }
}
