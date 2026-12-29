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

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final class InvoiceDiscountsCest
{
    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->invoiceIds as $invoiceId) {
            $I->sendDELETE('/invoices/' . $invoiceId);
        }
        $this->invoiceIds = [];
        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        $this->counterpartyIds = [];
    }

    public function lineAndInvoiceDiscountsRecalculateTotals(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $invoiceId = $this->createInvoice($I);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Товар со скидкой',
            'quantity' => '2',
            'price' => 10000,
            'vatRate' => 20,
            'discountPercent' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 10,
                'subtotal' => 20000,
                'discountAmount' => 2000,
                'netAmount' => 18000,
                'allocatedInvoiceDiscount' => 0,
                'amount' => 18000,
                'totalAmount' => 18000,
                'vatAmount' => 3000,
            ],
        ]);
        $itemA = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Товар без скидки',
            'quantity' => '1',
            'price' => 30000,
            'vatRate' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $itemB = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPATCH('/invoices/' . $invoiceId, ['discountPercent' => 5]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 5,
                'subtotal' => 50000,
                'lineDiscountAmount' => 2000,
                'invoiceDiscountAmount' => 2400,
                'amount' => 45600,
                'totalAmount' => 45600,
                'vatAmount' => 5441,
            ],
        ]);

        $I->sendGET('/invoices/' . $invoiceId . '/items');
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $itemA, 'allocatedInvoiceDiscount' => 900, 'amount' => 17100, 'vatAmount' => 2850],
                ['id' => $itemB, 'allocatedInvoiceDiscount' => 1500, 'amount' => 28500, 'vatAmount' => 2591],
            ],
        ]);

        $I->sendPATCH('/invoices/' . $invoiceId . '/items/' . $itemA, ['discountPercent' => 0]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseContainsJson([
            'data' => [
                'subtotal' => 50000,
                'lineDiscountAmount' => 0,
                'invoiceDiscountAmount' => 2500,
                'amount' => 47500,
                'totalAmount' => 47500,
            ],
        ]);
    }

    public function zeroDiscountPreservesLegacyValues(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $invoiceId = $this->createInvoice($I);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Работа',
            'quantity' => '2.5',
            'price' => 10000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 0,
                'subtotal' => 25000,
                'discountAmount' => 0,
                'amount' => 25000,
                'vatAmount' => 4167,
            ],
        ]);

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 0,
                'subtotal' => 25000,
                'lineDiscountAmount' => 0,
                'invoiceDiscountAmount' => 0,
                'amount' => 25000,
                'totalAmount' => 25000,
                'vatAmount' => 4167,
            ],
        ]);
    }

    public function invalidDiscountsRejected(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $invoiceId = $this->createInvoice($I);

        foreach ([-1, 101, 150] as $invalid) {
            $I->sendPATCH('/invoices/' . $invoiceId, ['discountPercent' => $invalid]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        }

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Некорректная скидка',
            'quantity' => '1',
            'price' => 10000,
            'discountPercent' => 101,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Некорректная скидка',
            'quantity' => '1',
            'price' => 10000,
            'discountPercent' => -5,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function manualInvoiceDiscountAppliesToSubtotal(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/counterparties', ['name' => 'Контрагент ручной скидки ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/invoices', [
            'number' => 'СЧ-СКИДКА-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-01',
            'amount' => 10000,
            'discountPercent' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 10,
                'subtotal' => 10000,
                'invoiceDiscountAmount' => 1000,
                'amount' => 9000,
                'totalAmount' => 9000,
                'vatAmount' => 0,
            ],
        ]);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendPATCH('/invoices/' . $invoiceId, ['discountPercent' => 25]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'subtotal' => 10000,
                'invoiceDiscountAmount' => 2500,
                'amount' => 7500,
                'totalAmount' => 7500,
            ],
        ]);
    }

    public function discountCannotLowerInvoiceBelowPaidAmount(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $invoiceId = $this->createInvoice($I);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Товар',
            'quantity' => '1',
            'price' => 10000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/wallets', ['name' => 'Кошелёк скидки ' . bin2hex(random_bytes(2)), 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/invoices/' . $invoiceId . '/payments', [
            'amount' => 8000,
            'walletId' => $walletId,
            'date' => '2026-09-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);

        $I->sendPATCH('/invoices/' . $invoiceId, ['discountPercent' => 30]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseContainsJson(['data' => ['amount' => 10000, 'paidAmount' => 8000]]);

        if ($transactionId > 0) {
            $I->sendDELETE('/transactions/' . $transactionId);
        }
        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    private function createInvoice(ApiTester $I): int
    {
        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/counterparties', ['name' => 'Контрагент скидок ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/invoices', [
            'number' => 'СЧ-СКИДКИ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-01',
            'amount' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        return $invoiceId;
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
