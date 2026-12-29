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

namespace App\Module\Invoice\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\Exception\InvoiceNotFoundException;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceItemServiceInterface;
use App\Module\Invoice\Domain\Service\InvoiceTotalsCalculator;
use Cycle\Database\DatabaseInterface;

use function array_key_exists;

final readonly class InvoiceItemService implements InvoiceItemServiceInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private InvoiceItemRepositoryInterface $items,
        private DatabaseInterface $database,
        private AuditServiceInterface $audit,
        private InvoiceTotalsCalculator $calculator,
    ) {
    }

    public function list(int $invoiceId): array
    {
        $this->requireInvoice($invoiceId);

        return $this->items->findByInvoice($invoiceId);
    }

    public function add(int $invoiceId, array $data, ?int $actorId = null): InvoiceItem
    {
        $this->requireInvoice($invoiceId);
        $sortOrder = isset($data['sortOrder'])
            ? (int) $data['sortOrder']
            : ($this->items->maxSortOrder($invoiceId) + 10);
        $item = $this->makeItem($invoiceId, $data, $sortOrder);
        $result = $item;

        $this->database->transaction(function () use ($invoiceId, $item, $actorId, &$result): void {
            $this->items->save($item);
            $items = $this->recalculateInvoice($invoiceId);
            $id = $item->getId();
            foreach ($items as $candidate) {
                if ($candidate->getId() === $id) {
                    $result = $candidate;
                    break;
                }
            }
            $this->audit->log('invoice', (string) $invoiceId, AuditAction::Update, $actorId, [
                'itemAdded' => $item->getName(),
            ]);
        });

        return $result;
    }

    public function update(int $invoiceId, int $itemId, array $data, ?int $actorId = null): InvoiceItem
    {
        $this->requireInvoice($invoiceId);
        $item = $this->requireItem($invoiceId, $itemId);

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
            $item->changeProductId($data['productId'] === null ? null : (int) $data['productId']);
        }
        if (array_key_exists('sortOrder', $data)) {
            $item->changeSortOrder((int) $data['sortOrder']);
        }

        $result = $item;
        $this->database->transaction(function () use ($invoiceId, $item, $itemId, $actorId, &$result): void {
            $this->items->save($item);
            $items = $this->recalculateInvoice($invoiceId);
            foreach ($items as $candidate) {
                if ($candidate->getId() === $itemId) {
                    $result = $candidate;
                    break;
                }
            }
            $this->audit->log('invoice', (string) $invoiceId, AuditAction::Update, $actorId, [
                'itemUpdated' => $item->getName(),
            ]);
        });

        return $result;
    }

    public function delete(int $invoiceId, int $itemId, ?int $actorId = null): void
    {
        $this->requireInvoice($invoiceId);
        $item = $this->requireItem($invoiceId, $itemId);
        $name = $item->getName();

        $this->database->transaction(function () use ($invoiceId, $item, $name, $actorId): void {
            $this->items->delete($item);
            $this->recalculateInvoice($invoiceId);
            $this->audit->log('invoice', (string) $invoiceId, AuditAction::Update, $actorId, [
                'itemDeleted' => $name,
            ]);
        });
    }

    public function replace(int $invoiceId, array $items, ?int $actorId = null): array
    {
        $this->requireInvoice($invoiceId);
        $entities = [];
        foreach ($items as $index => $data) {
            $entities[] = $this->makeItem($invoiceId, $data, isset($data['sortOrder']) ? (int) $data['sortOrder'] : $index * 10);
        }

        $result = [];
        $this->database->transaction(function () use ($invoiceId, $entities, $actorId, &$result): void {
            $this->items->deleteByInvoice($invoiceId);
            foreach ($entities as $entity) {
                $this->items->save($entity);
            }
            $result = $this->recalculateInvoice($invoiceId);
            $this->audit->log('invoice', (string) $invoiceId, AuditAction::Update, $actorId, [
                'itemsReplaced' => count($entities),
            ]);
        });

        return $result;
    }

    public function import(int $invoiceId, array $items, ?int $actorId = null): int
    {
        return count($this->replace($invoiceId, $items, $actorId));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function makeItem(int $invoiceId, array $data, int $sortOrder): InvoiceItem
    {
        $productId = $data['productId'] ?? null;
        $vatRate = $data['vatRate'] ?? null;

        return new InvoiceItem(
            invoiceId: $invoiceId,
            name: (string) $data['name'],
            quantity: (string) $data['quantity'],
            price: (int) $data['price'],
            productId: $productId === null ? null : (int) $productId,
            unit: isset($data['unit']) ? (string) $data['unit'] : 'шт',
            vatRate: $vatRate === null ? null : (int) $vatRate,
            sortOrder: $sortOrder,
            discountPercent: (int) ($data['discountPercent'] ?? 0),
        );
    }

    /**
     * @return list<InvoiceItem>
     */
    private function recalculateInvoice(int $invoiceId): array
    {
        $invoice = $this->invoices->findById($invoiceId)
            ?? throw InvoiceNotFoundException::forId($invoiceId);
        $items = $this->items->findByInvoice($invoiceId);
        $totals = $this->calculator->calculate($items, $invoice->getDiscountPercent());

        foreach ($totals->lines as $line) {
            $item = $items[$line->index] ?? null;
            if ($item === null) {
                continue;
            }

            if ($item->applyCalculatedAmounts($line->amount, $line->vatAmount)) {
                $this->items->save($item);
            }
        }

        $invoice->applyCalculatedTotals($totals);
        $this->invoices->save($invoice);

        return $items;
    }

    private function requireInvoice(int $invoiceId): void
    {
        if ($this->invoices->findById($invoiceId) === null) {
            throw InvoiceNotFoundException::forId($invoiceId);
        }
    }

    private function requireItem(int $invoiceId, int $itemId): InvoiceItem
    {
        $item = $this->items->findById($itemId);
        if ($item === null || $item->getInvoiceId() !== $invoiceId) {
            throw InvoiceNotFoundException::forId($itemId);
        }

        return $item;
    }
}
