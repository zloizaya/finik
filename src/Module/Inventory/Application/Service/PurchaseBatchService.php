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
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Entity\PurchaseBatchItem;
use App\Module\Inventory\Domain\Entity\PurchaseBatchRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Enum\PurchaseBatchKind;
use App\Module\Inventory\Domain\Enum\PurchaseBatchStatus;
use App\Module\Inventory\Domain\Exception\PurchaseBatchEmailException;
use App\Module\Inventory\Domain\Exception\PurchaseBatchNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestItemNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotProcurableException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestNotFoundException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestOverProcurementException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseBatchRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\PurchaseBatchServiceInterface;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchDocument;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchDocumentItem;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchPdf;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\MoneyFormatter;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_keys;
use function count;
use function filter_var;
use function sprintf;
use function trim;

use const FILTER_VALIDATE_EMAIL;

final readonly class PurchaseBatchService implements PurchaseBatchServiceInterface
{
    public function __construct(
        private PurchaseBatchRepositoryInterface $batches,
        private PurchaseBatchItemRepositoryInterface $batchItems,
        private PurchaseBatchRequestRepositoryInterface $batchRequests,
        private PurchaseRequestRepositoryInterface $requests,
        private PurchaseRequestItemRepositoryInterface $requestItems,
        private WarehouseRepositoryInterface $warehouses,
        private CounterpartyRepositoryInterface $counterparties,
        private ProductRepositoryInterface $products,
        private UserRepositoryInterface $users,
        private PurchaseBatchPdfRendererInterface $pdfRenderer,
        private PurchaseBatchEmailSenderInterface $emailSender,
        private AuditServiceInterface $audit,
        private DatabaseInterface $database,
    ) {
    }

    public function create(
        int $buyerId,
        string $kind,
        ?int $warehouseId,
        ?DateTimeImmutable $desiredDate,
        ?int $supplierId,
        ?string $notes,
        array $items,
    ): PurchaseBatch {
        if ($items === []) {
            throw new InvalidArgumentException('Purchase batch must contain at least one item.');
        }

        $kindEnum = PurchaseBatchKind::tryFrom($kind);
        if ($kindEnum === null) {
            throw new InvalidArgumentException('Unsupported purchase batch kind: ' . $kind . '.');
        }

        $seen = [];
        foreach ($items as $row) {
            $itemId = $row['purchaseRequestItemId'];
            $quantity = $row['quantity'];

            if ($itemId < 1) {
                throw new InvalidArgumentException('Purchase request item id must be positive.');
            }
            if ($quantity < 1) {
                throw new InvalidArgumentException('Purchase batch item quantity must be positive.');
            }
            if (isset($seen[$itemId])) {
                throw new InvalidArgumentException(
                    'Purchase request item ' . $itemId . ' is included in the batch more than once.',
                );
            }

            $seen[$itemId] = true;
        }

        return $this->database->transaction(function () use (
            $buyerId,
            $kindEnum,
            $warehouseId,
            $desiredDate,
            $supplierId,
            $notes,
            $items,
            $seen,
        ): PurchaseBatch {
            /** @var list<int> $itemIds */
            $itemIds = array_keys($seen);

            $lockedItems = $this->requestItems->findByIdsForUpdate($itemIds);
            /** @var array<int, PurchaseRequestItem> $itemsById */
            $itemsById = [];
            foreach ($lockedItems as $item) {
                $itemsById[(int) $item->getId()] = $item;
            }

            foreach ($itemIds as $itemId) {
                if (!isset($itemsById[$itemId])) {
                    throw PurchaseRequestItemNotFoundException::forId($itemId);
                }
            }

            $warehouse = $this->resolveWarehouse($warehouseId);
            if ($supplierId !== null && $this->counterparties->findById($supplierId) === null) {
                throw CounterpartyNotFoundException::forId($supplierId);
            }

            /** @var array<int, true> $requestIdSet */
            $requestIdSet = [];
            foreach ($itemsById as $item) {
                $requestIdSet[$item->getPurchaseRequestId()] = true;
            }

            $requestIds = array_keys($requestIdSet);
            sort($requestIds);

            /** @var array<int, PurchaseRequest> $requests */
            $requests = [];
            foreach ($requestIds as $requestId) {
                $request = $this->requests->findByIdForUpdate($requestId);
                if ($request === null) {
                    throw PurchaseRequestNotFoundException::forId($requestId);
                }
                $requests[$requestId] = $request;
            }

            $total = 0;
            foreach ($items as $row) {
                $requestItem = $itemsById[$row['purchaseRequestItemId']];
                $request = $requests[$requestItem->getPurchaseRequestId()];

                if (!$request->isProcurable()) {
                    throw PurchaseRequestNotProcurableException::forStatus(
                        $request->getNumber(),
                        $request->getStatus(),
                    );
                }

                $remaining = $requestItem->getRemainingQuantity();
                if ($row['quantity'] > $remaining) {
                    throw PurchaseRequestOverProcurementException::forItem(
                        itemId: (int) $requestItem->getId(),
                        requested: $requestItem->getQuantity(),
                        alreadyProcured: $requestItem->getProcuredQuantity(),
                        requestedNow: $row['quantity'],
                    );
                }

                $total += $row['quantity'] * $requestItem->getEstimatedUnitPrice();
            }

            $batch = new PurchaseBatch(
                number: $this->nextNumber(),
                buyerId: $buyerId,
                totalAmount: $total,
                kind: $kindEnum,
                warehouseId: $warehouse?->getId(),
                desiredDate: $desiredDate,
                supplierId: $supplierId,
                notes: $notes,
            );
            $this->batches->save($batch);

            $batchId = (int) $batch->getId();
            $includedAt = new DateTimeImmutable();

            /** @var array<int, true> $affectedRequestIds */
            $affectedRequestIds = [];

            foreach ($items as $row) {
                $requestItem = $itemsById[$row['purchaseRequestItemId']];

                $this->batchItems->save(
                    PurchaseBatchItem::fromRequestItem($batchId, $requestItem, $row['quantity']),
                );

                $requestItem->procure($row['quantity']);
                $this->requestItems->save($requestItem);

                $affectedRequestIds[$requestItem->getPurchaseRequestId()] = true;
            }

            /** @var list<PurchaseBatchRequest> $links */
            $links = [];
            foreach (array_keys($affectedRequestIds) as $requestId) {
                $request = $requests[$requestId];

                $fullyProcured = true;
                foreach ($this->requestItems->findByRequest($requestId) as $requestItem) {
                    if (!$requestItem->isFullyProcured()) {
                        $fullyProcured = false;
                        break;
                    }
                }

                if ($fullyProcured) {
                    $request->markClosed();
                } else {
                    $request->markInProcurement();
                }
                $this->requests->save($request);

                $links[] = new PurchaseBatchRequest($batchId, $requestId, $includedAt);
            }

            $this->batchRequests->saveAll($links);

            return $batch;
        });
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?int $supplierId = null,
        ?int $buyerId = null,
        ?string $search = null,
    ): PaginatedResult {
        /** @var PaginatedResult<PurchaseBatch> $page */
        $page = $this->batches->findPage(
            $params,
            $status,
            $warehouseId,
            $supplierId,
            $buyerId,
            $search,
        );

        return $page;
    }

    public function findById(int $id): ?PurchaseBatch
    {
        return $this->batches->findById($id);
    }

    public function findItems(int $id): array
    {
        return $this->batchItems->findByBatch($id);
    }

    public function findRequestLinks(int $id): array
    {
        return $this->batchRequests->findByBatch($id);
    }

    public function findOrFail(int $id): PurchaseBatch
    {
        $batch = $this->batches->findById($id);
        if ($batch === null) {
            throw PurchaseBatchNotFoundException::forId($id);
        }

        return $batch;
    }

    public function generatePdf(int $id): PurchaseBatchPdf
    {
        $batch = $this->findOrFail($id);
        $contents = $this->pdfRenderer->render($this->buildDocument($batch));

        // Печать не должна падать из-за гонки статусов: фиксируем только
        // переход draft → pdf_generated, повторная печать статус не меняет.
        $this->database->transaction(function () use ($id): void {
            $locked = $this->batches->findByIdForUpdate($id);
            if ($locked === null) {
                throw PurchaseBatchNotFoundException::forId($id);
            }

            if ($locked->getStatus() === PurchaseBatchStatus::DRAFT) {
                $locked->markPdfGenerated(new DateTimeImmutable());
                $this->batches->save($locked);
            }
        });

        return new PurchaseBatchPdf(
            contents: $contents,
            fileName: 'purchase-batch-' . $batch->getNumber() . '.pdf',
        );
    }

    public function sendEmail(int $id, ?string $recipient, int $userId): string
    {
        $batch = $this->findOrFail($id);
        $statusBefore = $batch->getStatus()->value;
        $supplier = $this->supplier($batch);

        $recipient = $recipient === null ? '' : trim($recipient);
        if ($recipient === '') {
            $recipient = trim((string) $supplier?->getEmail());
        }
        if ($recipient === '') {
            throw PurchaseBatchEmailException::missingRecipient();
        }
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw PurchaseBatchEmailException::invalidRecipient($recipient);
        }

        $pdf = $this->generatePdf($id);
        $batch = $this->findOrFail($id);

        $subject = 'Партия закупки ' . $batch->getNumber();
        $body = "Здравствуйте!\n\n"
            . 'Во вложении PDF партии закупки ' . $batch->getNumber() . " от "
            . $batch->getCreatedAt()->format('d.m.Y') . ".\n"
            . 'Поставщик: ' . ($supplier?->getName() ?? 'не указан') . "\n"
            . 'Сумма: ' . MoneyFormatter::format($batch->getTotalAmount(), $batch->getCurrency()) . "\n\n"
            . 'Документ сформирован автоматически в Finik.';

        $this->emailSender->send($recipient, $subject, $body, $pdf);

        $this->audit->log(
            'purchase_batch',
            (string) $id,
            AuditAction::Update,
            $userId,
            [
                'action' => 'purchase-batch.email',
                'recipient' => ['old' => null, 'new' => $recipient],
                'status' => [
                    'old' => $statusBefore,
                    'new' => $batch->getStatus()->value,
                ],
            ],
        );

        return $recipient;
    }

    public function markSent(int $id, int $userId): PurchaseBatch
    {
        return $this->database->transaction(function () use ($id, $userId): PurchaseBatch {
            $batch = $this->batches->findByIdForUpdate($id);
            if ($batch === null) {
                throw PurchaseBatchNotFoundException::forId($id);
            }

            $previousStatus = $batch->getStatus();
            $sentAt = new DateTimeImmutable();
            $batch->markSent($sentAt);
            $this->batches->save($batch);

            $this->audit->log(
                'purchase_batch',
                (string) $id,
                AuditAction::Update,
                $userId,
                [
                    'action' => 'purchase-batch.mark-sent',
                    'status' => [
                        'old' => $previousStatus->value,
                        'new' => PurchaseBatchStatus::SENT->value,
                    ],
                    'sentAt' => ['old' => null, 'new' => $sentAt->format(DATE_ATOM)],
                ],
            );

            return $batch;
        });
    }

    private function buildDocument(PurchaseBatch $batch): PurchaseBatchDocument
    {
        $batchId = (int) $batch->getId();

        $items = [];
        foreach ($this->batchItems->findByBatch($batchId) as $batchItem) {
            $productId = $batchItem->getProductId();
            $product = $productId === null ? null : $this->products->findById($productId);

            $items[] = new PurchaseBatchDocumentItem(
                sku: $product?->getSku(),
                name: $product?->getName() ?? 'Товар удалён',
                unit: $batchItem->getUnit(),
                quantity: $batchItem->getQuantity(),
                unitPrice: $batchItem->getEstimatedUnitPrice(),
                vatRate: $batchItem->getVatRate(),
                totalAmount: $batchItem->getTotalAmount(),
                note: $batchItem->getNote(),
            );
        }

        $requestNumbers = [];
        foreach ($this->batchRequests->findByBatch($batchId) as $link) {
            $request = $this->requests->findById($link->getPurchaseRequestId());
            $requestNumbers[] = $request?->getNumber() ?? '#' . $link->getPurchaseRequestId();
        }

        $supplier = $this->supplier($batch);
        $warehouseId = $batch->getWarehouseId();
        $warehouse = $warehouseId === null ? null : $this->warehouses->findById($warehouseId);

        return new PurchaseBatchDocument(
            number: $batch->getNumber(),
            createdAt: $batch->getCreatedAt(),
            buyerName: $this->userName($batch->getBuyerId()),
            warehouseName: $warehouse?->getName(),
            desiredDate: $batch->getDesiredDate(),
            supplierName: $supplier?->getName(),
            supplierInn: $supplier?->getInn(),
            supplierKpp: $supplier?->getKpp(),
            items: $items,
            requestNumbers: $requestNumbers,
            totalAmount: $batch->getTotalAmount(),
            currency: $batch->getCurrency(),
            notes: $batch->getNotes(),
        );
    }

    private function supplier(PurchaseBatch $batch): ?Counterparty
    {
        $supplierId = $batch->getSupplierId();

        return $supplierId === null ? null : $this->counterparties->findById($supplierId);
    }

    private function userName(int $userId): ?string
    {
        $user = $this->users->findById($userId);
        if (!$user instanceof User) {
            return null;
        }

        $name = trim(($user->getLastName() ?? '') . ' ' . ($user->getFirstName() ?? ''));

        return $name !== '' ? $name : $user->getEmail();
    }

    private function resolveWarehouse(?int $warehouseId): ?Warehouse
    {
        if ($warehouseId !== null) {
            $warehouse = $this->warehouses->findById($warehouseId);
            if ($warehouse === null) {
                throw WarehouseNotFoundException::forId($warehouseId);
            }

            return $warehouse;
        }

        $warehouses = $this->warehouses->findAll();

        // Если склад в БД один — подставляем его; при нуле/нескольких
        // складах оставляем null: закупщик выберет склад позже.
        return count($warehouses) === 1 ? $warehouses[0] : null;
    }

    private function nextNumber(): string
    {
        $prefix = sprintf('PB-%s-', (new DateTimeImmutable())->format('Ymd'));
        $seq = $this->batches->countByNumberPrefix($prefix) + 1;

        return $prefix . sprintf('%03d', $seq);
    }
}
