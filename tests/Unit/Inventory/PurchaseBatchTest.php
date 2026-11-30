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

namespace App\Tests\Unit\Inventory;

use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Entity\PurchaseBatchItem;
use App\Module\Inventory\Domain\Enum\PurchaseBatchKind;
use App\Module\Inventory\Domain\Enum\PurchaseBatchStatus;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class PurchaseBatchTest extends Unit
{
    public function testBatchItemSnapshotComputesAmount(): void
    {
        $item = new PurchaseBatchItem(
            purchaseBatchId: 5,
            purchaseRequestItemId: 11,
            productId: 3,
            quantity: 4,
            unit: 'кг',
            estimatedUnitPrice: 12500,
            vatRate: 10,
            note: 'Срочно',
        );

        $this->assertSame(50000, $item->getTotalAmount());
        $this->assertSame('кг', $item->getUnit());
        $this->assertSame(12500, $item->getEstimatedUnitPrice());
        $this->assertSame(10, $item->getVatRate());
        $this->assertSame('Срочно', $item->getNote());
    }

    public function testBatchStartsAsDraftPurchase(): void
    {
        $batch = $this->makeBatch();

        $this->assertSame(PurchaseBatchStatus::DRAFT, $batch->getStatus());
        $this->assertSame(PurchaseBatchKind::PURCHASE, $batch->getKind());
        $this->assertSame(100000, $batch->getTotalAmount());
    }

    public function testBatchLifecycleDraftPdfSentClosed(): void
    {
        $batch = $this->makeBatch();
        $at = new DateTimeImmutable('2026-11-30 12:00:00');

        $batch->markPdfGenerated($at);
        $this->assertSame(PurchaseBatchStatus::PDF_GENERATED, $batch->getStatus());
        $this->assertSame($at, $batch->getPdfGeneratedAt());

        $batch->markSent($at);
        $this->assertSame(PurchaseBatchStatus::SENT, $batch->getStatus());
        $this->assertSame($at, $batch->getSentAt());

        $batch->close();
        $this->assertSame(PurchaseBatchStatus::CLOSED, $batch->getStatus());
    }

    public function testClosedBatchCannotBeCancelled(): void
    {
        $batch = $this->makeBatch();
        $batch->close();

        $this->expectException(PurchaseRequestInvalidTransitionException::class);
        $batch->cancel();
    }

    private function makeBatch(): PurchaseBatch
    {
        return new PurchaseBatch(
            number: 'PB-20261130-001',
            buyerId: 9,
            totalAmount: 100000,
            kind: PurchaseBatchKind::PURCHASE,
        );
    }
}
