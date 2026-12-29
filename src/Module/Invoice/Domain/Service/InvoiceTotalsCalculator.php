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

namespace App\Module\Invoice\Domain\Service;

use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\ValueObject\InvoiceLineTotals;
use App\Module\Invoice\Domain\ValueObject\InvoiceTotals;
use App\Shared\Domain\Money\Rounding;
use App\Shared\Domain\Money\Vat;
use InvalidArgumentException;

use function array_fill;
use function array_keys;
use function array_values;
use function count;
use function intdiv;
use function usort;

/**
 * Единый расчёт скидок и НДС счёта.
 *
 * 1. База строки = quantity × price (копейки).
 * 2. Скидка строки = percentOf(база, discountPercent строки), сумма после
 *    скидки строки = база − скидка строки.
 * 3. Скидка счёта = percentOf(сумма сумм после скидок строк,
 *    discountPercent счёта) и распределяется между строками пропорционально
 *    их суммам после скидки строки методом наибольших остатков (целочисленно,
 *    без float) так, чтобы распределённая сумма точно равнялась скидке счёта.
 * 4. Итоговая сумма строки = сумма после скидки строки − доля скидки счёта.
 * 5. НДС строки = Vat::included(итоговая сумма строки, ставка НДС) — как и
 *    раньше, НДС включён в сумму.
 *
 * При нулевых скидках результат совпадает с прежним расчётом (amount строки
 * = quantity × price, НДС = Vat::included(amount, rate)).
 */
final readonly class InvoiceTotalsCalculator
{
    /**
     * @param list<InvoiceItem> $items
     */
    public function calculate(array $items, int $invoiceDiscountPercent): InvoiceTotals
    {
        if ($invoiceDiscountPercent < 0 || $invoiceDiscountPercent > 100) {
            throw new InvalidArgumentException('Скидка должна быть от 0 до 100%.');
        }

        $items = array_values($items);
        $bases = [];
        $lineDiscounts = [];
        $nets = [];
        $vatRates = [];
        $subtotal = 0;
        $lineDiscountAmount = 0;
        $sumNet = 0;

        foreach ($items as $index => $item) {
            $base = $item->getSubtotal();
            $lineDiscount = $item->getDiscountAmount();
            $net = $base - $lineDiscount;

            $bases[$index] = $base;
            $lineDiscounts[$index] = $lineDiscount;
            $nets[$index] = $net;
            $vatRates[$index] = $item->getVatRate();

            $subtotal += $base;
            $lineDiscountAmount += $lineDiscount;
            $sumNet += $net;
        }

        $invoiceDiscountAmount = Rounding::percentOf($sumNet, $invoiceDiscountPercent);
        $allocations = $this->allocateLargestRemainder($nets, $sumNet, $invoiceDiscountAmount);

        $lines = [];
        $amount = 0;
        $vatAmount = 0;
        foreach (array_keys($nets) as $index) {
            $allocated = $allocations[$index];
            $lineAmount = $nets[$index] - $allocated;
            $lineVat = Vat::included($lineAmount, $vatRates[$index]);

            $lines[] = new InvoiceLineTotals(
                index: $index,
                base: $bases[$index],
                discountAmount: $lineDiscounts[$index],
                netAmount: $nets[$index],
                allocatedInvoiceDiscount: $allocated,
                amount: $lineAmount,
                vatAmount: $lineVat,
            );

            $amount += $lineAmount;
            $vatAmount += $lineVat;
        }

        return new InvoiceTotals(
            subtotal: $subtotal,
            lineDiscountAmount: $lineDiscountAmount,
            invoiceDiscountAmount: $invoiceDiscountAmount,
            amount: $amount,
            vatAmount: $vatAmount,
            lines: $lines,
        );
    }

    /**
     * Счёт без позиций: сумма до скидки задаётся вручную, НДС не считается.
     */
    public function calculateManual(int $subtotal, int $discountPercent): InvoiceTotals
    {
        return InvoiceTotals::manual($subtotal, $discountPercent);
    }

    /**
     * Пропорциональное распределение скидки счёта по строкам методом
     * наибольших остатков. Остаток от деления отдаётся строкам с наибольшим
     * remainder; при равенстве — строке с меньшим индексом (стабильный порядок).
     *
     * @param array<int, int> $nets суммы строк после скидок строк
     * @return array<int, int>
     */
    private function allocateLargestRemainder(array $nets, int $sumNet, int $total): array
    {
        $allocations = array_fill(0, count($nets), 0);
        if ($total === 0 || $sumNet === 0) {
            return $allocations;
        }

        $remainders = [];
        $allocated = 0;

        foreach ($nets as $index => $net) {
            if ($net <= 0) {
                $remainders[$index] = 0;
                continue;
            }

            $product = $total * $net;
            $quotient = intdiv($product, $sumNet);
            $remainders[$index] = $product % $sumNet;
            $allocations[$index] = $quotient;
            $allocated += $quotient;
        }

        $leftover = $total - $allocated;
        if ($leftover > 0) {
            $order = array_keys($remainders);
            usort($order, static function (int $left, int $right) use ($remainders): int {
                if ($remainders[$left] !== $remainders[$right]) {
                    return $remainders[$right] <=> $remainders[$left];
                }

                return $left <=> $right;
            });

            foreach ($order as $index) {
                if ($leftover <= 0) {
                    break;
                }
                if ($allocations[$index] >= $nets[$index]) {
                    continue;
                }

                $allocations[$index]++;
                $leftover--;
            }
        }

        return $allocations;
    }
}
