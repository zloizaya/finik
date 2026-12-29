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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Service\BankInvoiceCandidate;
use App\Module\Bank\Domain\Service\BankInvoiceMatchPolicy;
use App\Module\Bank\Domain\Service\InvoiceNumberMatcher;
use Codeception\Test\Unit;

final class BankInvoiceMatchPolicyTest extends Unit
{
    private const INN = '7700000001';
    private const PURPOSE = 'Оплата по счету №123 от 01.09.2026';

    private BankInvoiceMatchPolicy $policy;

    protected function _before(): void
    {
        $this->policy = new BankInvoiceMatchPolicy(new InvoiceNumberMatcher());
    }

    public function testSelectsSingleMatchingInvoice(): void
    {
        $candidate = $this->candidate();

        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$candidate],
        );

        $this->assertSame($candidate, $selected);
    }

    public function testSelectsByMatchingInnEvenIfMappedCounterpartyIdDiffers(): void
    {
        $candidate = $this->candidate(counterpartyId: 99);

        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$candidate],
        );

        $this->assertSame($candidate, $selected);
    }

    public function testSelectsByMappedCounterpartyWhenOperationInnIsAbsent(): void
    {
        $candidate = $this->candidate(counterpartyInn: null);

        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            null,
            [$candidate],
        );

        $this->assertSame($candidate, $selected);
    }

    public function testRejectsDifferentOperationInn(): void
    {
        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            '7700000002',
            [$this->candidate()],
        );

        $this->assertNull($selected);
    }

    public function testRejectsOperationInnWhenInvoiceCounterpartyInnIsMissing(): void
    {
        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$this->candidate(counterpartyInn: null)],
        );

        $this->assertNull($selected);
    }

    public function testRejectsWhenCounterpartyCannotBeConfirmed(): void
    {
        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            null,
            null,
            [$this->candidate()],
        ));

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            99,
            null,
            [$this->candidate(counterpartyInn: null)],
        ));

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            null,
            self::INN,
            [$this->candidate(counterpartyId: null)],
        ));
    }

    public function testRejectsWrongCurrency(): void
    {
        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'USD',
            10,
            self::INN,
            [$this->candidate()],
        ));

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$this->candidate(currency: 'USD')],
        ));
    }

    public function testTreatsEmptyAndRurCurrencyAsRub(): void
    {
        $candidate = $this->candidate(currency: '');

        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$candidate],
        );
        $this->assertSame($candidate, $selected);

        $rurCandidate = $this->candidate(currency: 'RUR');
        $selected = $this->policy->select(
            self::PURPOSE,
            100_000,
            'rub',
            10,
            self::INN,
            [$rurCandidate],
        );
        $this->assertSame($rurCandidate, $selected);
    }

    public function testRejectsOverpaymentAndAmountAboveOutstanding(): void
    {
        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_001,
            'RUB',
            10,
            self::INN,
            [$this->candidate(amount: 100_000)],
        ));

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            40_001,
            'RUB',
            10,
            self::INN,
            [$this->candidate(amount: 100_000, paidAmount: 60_000)],
        ));
    }

    public function testAllowsPartialPaymentAndFullOutstandingCoverage(): void
    {
        $partial = $this->candidate(amount: 100_000);

        $this->assertSame($partial, $this->policy->select(
            self::PURPOSE,
            40_000,
            'RUB',
            10,
            self::INN,
            [$partial],
        ));

        $almostPaid = $this->candidate(amount: 100_000, paidAmount: 60_000);

        $this->assertSame($almostPaid, $this->policy->select(
            self::PURPOSE,
            40_000,
            'RUB',
            10,
            self::INN,
            [$almostPaid],
        ));
    }

    public function testExcludesDraftPaidAndCancelledStatuses(): void
    {
        foreach (['draft', 'paid', 'cancelled'] as $status) {
            $this->assertNull($this->policy->select(
                self::PURPOSE,
                100_000,
                'RUB',
                10,
                self::INN,
                [$this->candidate(status: $status)],
            ), 'Status ' . $status . ' must not be auto-matched.');
        }
    }

    public function testIncludesSentPartiallyPaidAndOverdueStatuses(): void
    {
        foreach (['sent', 'partially_paid', 'overdue'] as $status) {
            $candidate = $this->candidate(status: $status);

            $this->assertSame($candidate, $this->policy->select(
                self::PURPOSE,
                100_000,
                'RUB',
                10,
                self::INN,
                [$candidate],
            ), 'Status ' . $status . ' must be auto-matched.');
        }
    }

    public function testExcludesPayableInvoiceForIncomingOperation(): void
    {
        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$this->candidate(kind: 'payable')],
        ));
    }

    public function testSkipsAmbiguousMatches(): void
    {
        $first = $this->candidate(invoiceId: 1);
        $second = $this->candidate(invoiceId: 2);

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            100_000,
            'RUB',
            10,
            self::INN,
            [$first, $second],
        ));
    }

    public function testIgnoresNonMatchingNumberAndInvalidAmount(): void
    {
        $this->assertNull($this->policy->select(
            'Оплата по счету №999',
            100_000,
            'RUB',
            10,
            self::INN,
            [$this->candidate()],
        ));

        $this->assertNull($this->policy->select(
            self::PURPOSE,
            0,
            'RUB',
            10,
            self::INN,
            [$this->candidate()],
        ));

        $this->assertNull($this->policy->select(
            '   ',
            100_000,
            'RUB',
            10,
            self::INN,
            [$this->candidate()],
        ));
    }

    private function candidate(
        int $invoiceId = 5,
        string $number = '123',
        string $status = 'sent',
        string $kind = 'receivable',
        string $currency = 'RUB',
        ?int $counterpartyId = 10,
        ?string $counterpartyInn = self::INN,
        int $amount = 100_000,
        int $paidAmount = 0,
    ): BankInvoiceCandidate {
        return new BankInvoiceCandidate(
            $invoiceId,
            $number,
            $status,
            $kind,
            $currency,
            $counterpartyId,
            $counterpartyInn,
            $amount,
            $paidAmount,
        );
    }
}
