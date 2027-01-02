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

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;
use function rawurlencode;
use function strlen;

/**
 * Тесты генерации PDF (H2): счёт, акт, счёт-фактура, договор.
 */
final class PdfCest
{
    private string $suffix = '';

    public function invoicePdfReturnsDocument(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'Счет INV-' . $this->suffix . ' от 20.09.2026.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="invoice_INV-' . $this->suffix . '_2026-09-20.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $this->seePdfBody($I);
    }

    public function invoiceActPdfReturnsDocument(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        $I->sendGET('/invoices/' . $invoiceId . '/act/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'Акт INV-' . $this->suffix . ' от 20.09.2026.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="act_INV-' . $this->suffix . '_2026-09-20.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $this->seePdfBody($I);
    }

    public function vatInvoicePdfReturnsDocument(ApiTester $I): void
    {
        $vatInvoiceId = $this->createVatInvoice($I);

        $I->sendGET('/vat-invoices/' . $vatInvoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'Счет-фактура SF-' . $this->suffix . ' от 20.09.2026.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="vat_invoice_SF-' . $this->suffix . '_2026-09-20.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $this->seePdfBody($I);
    }

    public function contractPdfReturnsDocument(ApiTester $I): void
    {
        $contractId = $this->createContract($I);

        $I->sendGET('/contracts/' . $contractId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'Договор CT-' . $this->suffix . ' от 01.09.2026.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="contract_CT-' . $this->suffix . '_2026-09-01.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $this->seePdfBody($I);
    }

    public function invoicePdfAfterInlineUpdateUsesCurrentNumberAndDate(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/invoices/' . $invoiceId, [
            'number' => 'NEW-' . $this->suffix,
            'issuedAt' => '2027-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'Счет NEW-' . $this->suffix . ' от 15.01.2027.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="invoice_NEW-' . $this->suffix . '_2027-01-15.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $this->seePdfBody($I);
    }

    public function unknownInvoiceReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/invoices/99999999/pdf');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function unknownVatInvoiceReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/vat-invoices/99999999/pdf');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function unknownContractReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/contracts/99999999/pdf');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deletedInvoiceReturnsNotFound(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function pdfForbiddenWithoutToken(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        $I->amBearerAuthenticated('invalid-token');
        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function pdfAllowedForAccountant(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);
        $vatInvoiceId = $this->createVatInvoice($I);

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/vat-invoices/' . $vatInvoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function vatInvoicePdfForbiddenForManager(ApiTester $I): void
    {
        $vatInvoiceId = $this->createVatInvoice($I);

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/vat-invoices/' . $vatInvoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function _before(ApiTester $I): void
    {
        $this->suffix = bin2hex(random_bytes(4));
    }

    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    private function seePdfBody(ApiTester $I): void
    {
        $body = (string) $I->grabResponse();
        $I->assertStringStartsWith('%PDF-', $body);
        $I->assertGreaterThan(1000, strlen($body));
    }

    private function createCounterparty(ApiTester $I): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Контрагент PDF-' . $this->suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createInvoice(ApiTester $I): string
    {
        $counterpartyId = $this->createCounterparty($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'INV-' . $this->suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-20',
            'dueAt' => '2026-10-05',
            'amount' => 125000,
            'description' => 'Услуги по договору',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createVatInvoice(ApiTester $I): string
    {
        $counterpartyId = $this->createCounterparty($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'SF-' . $this->suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'issuedAt' => '2026-09-20',
            'netAmount' => 100000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createContract(ApiTester $I): string
    {
        $counterpartyId = $this->createCounterparty($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contracts', [
            'number' => 'CT-' . $this->suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-09-01',
            'validFrom' => '2026-09-01',
            'validTo' => '2026-12-31',
            'amount' => 500000,
            'subject' => 'Оказание услуг по разработке ПО',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
