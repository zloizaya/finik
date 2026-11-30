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

use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Enum\PurchaseApprovalStatus;
use App\Module\Inventory\Domain\Enum\PurchasePriority;
use App\Module\Inventory\Domain\Enum\PurchaseRequestStatus;
use App\Module\Inventory\Domain\Exception\PurchaseRequestApprovalException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestInvalidTransitionException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestOverProcurementException;
use App\Module\Inventory\Domain\Exception\PurchaseRequestSelfApprovalException;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;

final class PurchaseRequestTest extends Unit
{
    public function testItemAmountIsQuantityTimesUnitPriceInKopecks(): void
    {
        $item = new PurchaseRequestItem(
            purchaseRequestId: 1,
            productId: 10,
            quantity: 3,
            unit: 'шт',
            estimatedUnitPrice: 12500,
            vatRate: 20,
        );

        $this->assertSame(37500, $item->getTotalAmount());
        $this->assertSame(3, $item->getRemainingQuantity());
        $this->assertFalse($item->isFullyProcured());
    }

    public function testItemRejectsZeroQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PurchaseRequestItem(1, 10, 0, 'шт', 100);
    }

    public function testItemRejectsNegativePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PurchaseRequestItem(1, 10, 1, 'шт', -1);
    }

    public function testProcurementCannotExceedRequestedQuantity(): void
    {
        $item = new PurchaseRequestItem(1, 10, 5, 'шт', 1000);

        $item->procure(2);
        $item->procure(3);

        $this->assertSame(5, $item->getProcuredQuantity());
        $this->assertSame(0, $item->getRemainingQuantity());
        $this->assertTrue($item->isFullyProcured());

        $this->expectException(PurchaseRequestOverProcurementException::class);
        $item->procure(1);
    }

    public function testApprovalMovesRequestToApproved(): void
    {
        $request = $this->makeRequest(requestedBy: 7);
        $approval = new PurchaseRequestApproval((int) $request->getId() ?: 1);
        $at = new DateTimeImmutable('2026-11-30 12:00:00');

        $approval->approve(9, 'Согласовано', $at);
        $request->approve(9, $at);

        $this->assertSame(PurchaseRequestStatus::APPROVED, $request->getStatus());
        $this->assertSame(9, $request->getDecidedByUserId());
        $this->assertSame($at, $request->getDecidedAt());
        $this->assertSame(PurchaseApprovalStatus::APPROVED, $approval->getStatus());
    }

    public function testRequesterCannotApproveOwnRequest(): void
    {
        $request = $this->makeRequest(requestedBy: 7);

        $this->expectException(PurchaseRequestSelfApprovalException::class);
        $request->approve(7, new DateTimeImmutable());
    }

    public function testRejectedRequestCannotBeApprovedAgain(): void
    {
        $request = $this->makeRequest(requestedBy: 7);
        $request->reject(9, new DateTimeImmutable());

        $this->assertSame(PurchaseRequestStatus::REJECTED, $request->getStatus());

        $this->expectException(PurchaseRequestInvalidTransitionException::class);
        $request->approve(9, new DateTimeImmutable());
    }

    public function testRejectRequiresCommentInApprovalRow(): void
    {
        $approval = new PurchaseRequestApproval(1);

        $this->expectException(PurchaseRequestApprovalException::class);
        $approval->reject(9, '   ', new DateTimeImmutable());
    }

    public function testApprovalRowsCarryOrderedSteps(): void
    {
        $first = new PurchaseRequestApproval(1, 1);
        $second = new PurchaseRequestApproval(1, 2);

        $this->assertSame(1, $first->getStep());
        $this->assertSame(2, $second->getStep());
    }

    public function testDraftHeaderCanBeUpdatedButDecidedRequestCannot(): void
    {
        $request = $this->makeRequest(requestedBy: 7);
        $request->updateHeader(
            PurchasePriority::URGENT,
            'Новое обоснование',
            3,
            4,
            'rub',
        );
        $request->updateTotalAmount(30000);

        $this->assertSame(PurchasePriority::URGENT, $request->getPriority());
        $this->assertSame('Новое обоснование', $request->getJustification());
        $this->assertSame(3, $request->getDepartmentId());
        $this->assertSame(4, $request->getProjectId());
        $this->assertSame('RUB', $request->getCurrency());
        $this->assertSame(30000, $request->getTotalAmount());

        $request->approve(9, new DateTimeImmutable());

        $this->expectException(PurchaseRequestInvalidTransitionException::class);
        $request->updateHeader(
            PurchasePriority::NORMAL,
            null,
            null,
            null,
            'RUB',
        );
    }

    public function testCancelledRequestCannotBeProcured(): void
    {
        $request = $this->makeRequest(requestedBy: 7);
        $request->cancel();

        $this->assertSame(PurchaseRequestStatus::CANCELLED, $request->getStatus());
        $this->assertFalse($request->isProcurable());

        $this->expectException(PurchaseRequestInvalidTransitionException::class);
        $request->markInProcurement();
    }

    public function testApprovedRequestMovesToInProcurementAndClosed(): void
    {
        $request = $this->makeRequest(requestedBy: 7);
        $request->approve(9, new DateTimeImmutable());

        $request->markInProcurement();
        $this->assertSame(PurchaseRequestStatus::IN_PROCUREMENT, $request->getStatus());

        $request->markClosed();
        $this->assertSame(PurchaseRequestStatus::CLOSED, $request->getStatus());
    }

    private function makeRequest(int $requestedBy): PurchaseRequest
    {
        return new PurchaseRequest(
            number: 'PRQ-20261130-001',
            requestedByUserId: $requestedBy,
            totalAmount: 25000,
        );
    }
}
