<?php

declare(strict_types=1);

namespace App\Tests\Unit\Invoice;

use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\Service\InvoiceTotalsCalculator;
use App\Shared\Domain\Money\Rounding;
use App\Shared\Domain\Money\Vat;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class InvoiceTotalsCalculatorTest extends Unit
{
    private InvoiceTotalsCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new InvoiceTotalsCalculator();
    }

    public function testZeroDiscountsKeepLegacyLineAmountsAndVat(): void
    {
        $items = [
            $this->item('2.5', 10000, 20),
            $this->item('3', 10000, 10),
            $this->item('1', 5000, null),
        ];

        $totals = $this->calculator->calculate($items, 0);

        self::assertSame(60000, $totals->subtotal);
        self::assertSame(0, $totals->lineDiscountAmount);
        self::assertSame(0, $totals->invoiceDiscountAmount);
        self::assertSame(60000, $totals->amount);
        self::assertSame(25000, $totals->lines[0]->amount);
        self::assertSame(4167, $totals->lines[0]->vatAmount);
        self::assertSame(30000, $totals->lines[1]->amount);
        self::assertSame(2727, $totals->lines[1]->vatAmount);
        self::assertSame(5000, $totals->lines[2]->amount);
        self::assertSame(0, $totals->lines[2]->vatAmount);
        self::assertSame(4167 + 2727, $totals->vatAmount);
        self::assertSame(60000, $totals->getTotalAmount());
    }

    public function testLineDiscountOnly(): void
    {
        $totals = $this->calculator->calculate([$this->item('2', 10000, 20, 10)], 0);

        self::assertSame(20000, $totals->subtotal);
        self::assertSame(2000, $totals->lineDiscountAmount);
        self::assertSame(0, $totals->invoiceDiscountAmount);
        self::assertSame(18000, $totals->amount);
        self::assertSame(3000, $totals->vatAmount);

        $line = $totals->lines[0];
        self::assertSame(20000, $line->base);
        self::assertSame(2000, $line->discountAmount);
        self::assertSame(18000, $line->netAmount);
        self::assertSame(0, $line->allocatedInvoiceDiscount);
        self::assertSame(18000, $line->amount);
        self::assertSame(3000, $line->vatAmount);
    }

    public function testInvoiceDiscountOnlyIsAllocatedAcrossLines(): void
    {
        $items = [
            $this->item('1', 10000, 20),
            $this->item('1', 20000, 20),
            $this->item('1', 30000, 20),
        ];

        $totals = $this->calculator->calculate($items, 10);

        self::assertSame(60000, $totals->subtotal);
        self::assertSame(0, $totals->lineDiscountAmount);
        self::assertSame(6000, $totals->invoiceDiscountAmount);
        self::assertSame(54000, $totals->amount);
        self::assertSame(9000, $totals->vatAmount);
        self::assertSame([1000, 2000, 3000], array_map(
            static fn($line): int => $line->allocatedInvoiceDiscount,
            $totals->lines,
        ));
        self::assertSame([9000, 18000, 27000], array_map(
            static fn($line): int => $line->amount,
            $totals->lines,
        ));
        self::assertSame([1500, 3000, 4500], array_map(
            static fn($line): int => $line->vatAmount,
            $totals->lines,
        ));
    }

    public function testBothDiscounts(): void
    {
        $items = [
            $this->item('1', 10000, 20, 10),
            $this->item('1', 20000, 20, 20),
        ];

        $totals = $this->calculator->calculate($items, 10);

        self::assertSame(30000, $totals->subtotal);
        self::assertSame(5000, $totals->lineDiscountAmount);
        self::assertSame(2500, $totals->invoiceDiscountAmount);
        self::assertSame(22500, $totals->amount);
        self::assertSame(3750, $totals->vatAmount);
        self::assertSame(900, $totals->lines[0]->allocatedInvoiceDiscount);
        self::assertSame(1600, $totals->lines[1]->allocatedInvoiceDiscount);
        self::assertSame(8100, $totals->lines[0]->amount);
        self::assertSame(14400, $totals->lines[1]->amount);
        self::assertSame(1350, $totals->lines[0]->vatAmount);
        self::assertSame(2400, $totals->lines[1]->vatAmount);
    }

    public function testMixedVatRatesAfterDiscounts(): void
    {
        $items = [
            $this->item('1', 10000, 20),
            $this->item('1', 10000, 10),
            $this->item('1', 10000, null),
        ];

        $totals = $this->calculator->calculate($items, 10);

        self::assertSame(30000, $totals->subtotal);
        self::assertSame(3000, $totals->invoiceDiscountAmount);
        self::assertSame(27000, $totals->amount);
        self::assertSame(9000, $totals->lines[0]->amount);
        self::assertSame(1500, $totals->lines[0]->vatAmount);
        self::assertSame(9000, $totals->lines[1]->amount);
        self::assertSame(818, $totals->lines[1]->vatAmount);
        self::assertSame(9000, $totals->lines[2]->amount);
        self::assertSame(0, $totals->lines[2]->vatAmount);
        self::assertSame(2318, $totals->vatAmount);
    }

    public function testLargestRemainderAllocationSumsExactlyAndBreaksTiesByIndex(): void
    {
        $items = [
            $this->item('1', 34),
            $this->item('1', 33),
            $this->item('1', 34),
        ];

        $totals = $this->calculator->calculate($items, 10);

        self::assertSame(101, $totals->subtotal);
        self::assertSame(10, $totals->invoiceDiscountAmount);
        self::assertSame([4, 3, 3], array_map(
            static fn($line): int => $line->allocatedInvoiceDiscount,
            $totals->lines,
        ));
        self::assertSame([30, 30, 31], array_map(
            static fn($line): int => $line->amount,
            $totals->lines,
        ));
        self::assertSame(91, $totals->amount);
        self::assertSame(
            $totals->invoiceDiscountAmount,
            array_sum(array_map(
                static fn($line): int => $line->allocatedInvoiceDiscount,
                $totals->lines,
            )),
        );
    }

    public function testFullDiscountsNeverProduceNegativeLines(): void
    {
        $items = [
            $this->item('1', 12345, 20, 100),
            $this->item('1', 5000, 10, 0),
        ];

        $totals = $this->calculator->calculate($items, 100);

        self::assertSame(17345, $totals->subtotal);
        self::assertSame(12345, $totals->lineDiscountAmount);
        self::assertSame(5000, $totals->invoiceDiscountAmount);
        self::assertSame(0, $totals->amount);
        self::assertSame(0, $totals->vatAmount);
        self::assertSame(0, $totals->lines[0]->amount);
        self::assertSame(0, $totals->lines[1]->amount);
        self::assertSame(0, $totals->lines[0]->allocatedInvoiceDiscount);
        self::assertSame(5000, $totals->lines[1]->allocatedInvoiceDiscount);
    }

    public function testIntegerRoundingIsUsedWithoutFloats(): void
    {
        $totals = $this->calculator->calculate([$this->item('1', 333, 20, 7)], 3);

        self::assertSame(Rounding::percentOf(333, 7), 23);
        self::assertSame(333, $totals->subtotal);
        self::assertSame(23, $totals->lineDiscountAmount);
        self::assertSame(310, $totals->lines[0]->netAmount);
        self::assertSame(Rounding::percentOf(310, 3), $totals->invoiceDiscountAmount);
        self::assertSame(9, $totals->invoiceDiscountAmount);
        self::assertSame(301, $totals->amount);
        self::assertSame(Vat::included(301, 20), 50);
        self::assertSame(50, $totals->vatAmount);

        $halfUp = $this->calculator->calculate([$this->item('1', 5, null, 10)], 0);
        self::assertSame(1, $halfUp->lineDiscountAmount);
        self::assertSame(4, $halfUp->amount);
    }

    public function testManualInvoiceDiscount(): void
    {
        $totals = $this->calculator->calculateManual(10000, 10);

        self::assertSame(10000, $totals->subtotal);
        self::assertSame(0, $totals->lineDiscountAmount);
        self::assertSame(1000, $totals->invoiceDiscountAmount);
        self::assertSame(9000, $totals->amount);
        self::assertSame(0, $totals->vatAmount);
        self::assertSame([], $totals->lines);

        self::assertSame(12345, $this->calculator->calculateManual(12345, 0)->amount);
        self::assertSame(0, $this->calculator->calculateManual(999, 100)->amount);
        self::assertSame(4, $this->calculator->calculateManual(5, 10)->amount);
    }

    public function testRejectsDiscountOutsideRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate([], 101);
    }

    public function testManualRejectsNegativeSubtotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculateManual(-1, 0);
    }

    private function item(string $quantity, int $price, ?int $vatRate = null, int $discountPercent = 0): InvoiceItem
    {
        return new InvoiceItem(
            invoiceId: 1,
            name: 'Позиция',
            quantity: $quantity,
            price: $price,
            vatRate: $vatRate,
            discountPercent: $discountPercent,
        );
    }
}
