<?php

declare(strict_types=1);

namespace App\Tests\Unit\Invoice;

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Service\InvoiceTotalsCalculator;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;

final class InvoiceDiscountEntityTest extends Unit
{
    public function testItemChangeDiscountRecalculatesLineAmountAndVat(): void
    {
        $item = new InvoiceItem(1, 'Работа', '2', 10000, vatRate: 20);

        self::assertSame(20000, $item->getAmount());
        self::assertSame(3333, $item->getVatAmount());

        $item->changeDiscountPercent(10);

        self::assertSame(10, $item->getDiscountPercent());
        self::assertSame(20000, $item->getSubtotal());
        self::assertSame(2000, $item->getDiscountAmount());
        self::assertSame(18000, $item->getNetAmount());
        self::assertSame(0, $item->getAllocatedInvoiceDiscount());
        self::assertSame(18000, $item->getAmount());
        self::assertSame(3000, $item->getVatAmount());
    }

    public function testItemApplyCalculatedAmountsTracksInvoiceDiscountAllocation(): void
    {
        $item = new InvoiceItem(1, 'Работа', '1', 10000, vatRate: 20, discountPercent: 10);

        self::assertTrue($item->applyCalculatedAmounts(8100, 1350));
        self::assertFalse($item->applyCalculatedAmounts(8100, 1350));
        self::assertSame(8100, $item->getTotalAmount());
        self::assertSame(900, $item->getAllocatedInvoiceDiscount());
        self::assertSame(1350, $item->getVatAmount());
    }

    public function testItemRejectsDiscountOutsideRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceItem(1, 'Работа', '1', 10000, discountPercent: 101);
    }

    public function testManualInvoiceCreationAppliesDiscount(): void
    {
        $invoice = new Invoice(
            'СЧ-1',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100000,
            discountPercent: 10,
        );

        self::assertSame(100000, $invoice->getSubtotal());
        self::assertSame(10, $invoice->getDiscountPercent());
        self::assertSame(0, $invoice->getLineDiscountAmount());
        self::assertSame(10000, $invoice->getInvoiceDiscountAmount());
        self::assertSame(90000, $invoice->getAmount());
        self::assertSame(90000, $invoice->getTotalAmount());
        self::assertSame(0, $invoice->getVatAmount());
    }

    public function testManualInvoiceChangeDiscountRecalculatesAmount(): void
    {
        $invoice = new Invoice(
            'СЧ-1',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100000,
        );

        $invoice->changeDiscountPercent(10);
        self::assertSame(90000, $invoice->getAmount());
        self::assertSame(10000, $invoice->getInvoiceDiscountAmount());

        $invoice->changeDiscountPercent(0);
        self::assertSame(100000, $invoice->getAmount());
        self::assertSame(0, $invoice->getInvoiceDiscountAmount());
    }

    public function testInvoiceCannotBecomeLessThanPaidAmount(): void
    {
        $invoice = new Invoice(
            'СЧ-1',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100000,
        );
        $invoice->registerPayment(50000);

        $this->expectException(InvalidArgumentException::class);
        $invoice->changeDiscountPercent(60);
    }

    public function testInvoiceAcceptsCalculatedItemTotals(): void
    {
        $calculator = new InvoiceTotalsCalculator();
        $items = [
            new InvoiceItem(1, 'A', '1', 10000, vatRate: 20),
            new InvoiceItem(1, 'B', '1', 20000, vatRate: 10),
        ];
        $totals = $calculator->calculate($items, 10);

        $invoice = new Invoice(
            'СЧ-1',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            0,
        );
        $invoice->applyCalculatedTotals($totals);

        self::assertSame(30000, $invoice->getSubtotal());
        self::assertSame(0, $invoice->getLineDiscountAmount());
        self::assertSame(3000, $invoice->getInvoiceDiscountAmount());
        self::assertSame(27000, $invoice->getAmount());
        self::assertSame($totals->vatAmount, $invoice->getVatAmount());
    }
}
