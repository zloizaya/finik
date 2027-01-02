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

/**
 * Тесты модуля НДС (G2): счета-фактуры и книга НДС GET /reports/vat.
 */
final readonly class VatInvoiceCest
{
    private const FROM = '2026-09-01';
    private const TO = '2026-09-30';

    public function _after(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET('/vat-invoices?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        /** @var array{data?: array{items?: list<array{id?: int}>}} $payload */
        $payload = json_decode($I->grabResponse(), true);
        $ids = [];
        foreach ($payload['data']['items'] ?? [] as $item) {
            if (isset($item['id'])) {
                $ids[] = (int) $item['id'];
            }
        }
        if ($ids !== []) {
            $this->deleteInvoices($I, $ids);
        }

        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function createVatInvoiceReturnsDraft(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'issuedAt' => '2026-09-05',
            'netAmount' => 10000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'number' => 'СФ-' . $suffix,
                'kind' => 'sale',
                'status' => 'draft',
                'counterpartyId' => $counterpartyId,
                'netAmount' => 10000,
                'vatAmount' => 2200,
                'grossAmount' => 12200,
                'vatRate' => 22,
                'contractId' => null,
                'invoiceId' => null,
            ],
        ]);
    }

    public function createFromInvoiceDefaultsToInvoiceDate(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-счёт-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-НДС-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-17',
            'amount' => 12200,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-ИСХ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => 10000,
            'vatRate' => 22,
            'invoiceId' => $invoiceId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'invoiceId' => $invoiceId,
                'issuedAt' => '2026-09-17',
            ],
        ]);
        $vatInvoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH('/invoices/' . $invoiceId, ['issuedAt' => '2026-09-18']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/vat-invoices/' . $vatInvoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['issuedAt' => '2026-09-17']]);

        $this->deleteInvoices($I, [$vatInvoiceId]);
        $I->sendDELETE('/invoices/' . $invoiceId);
    }

    public function createContactOnlyVatInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $contactId = $this->createContact($I, 'Контакт НДС-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-К-' . $suffix,
            'contactId' => $contactId,
            'kind' => 'sale',
            'issuedAt' => '2026-09-05',
            'netAmount' => 10000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'number' => 'СФ-К-' . $suffix,
                'counterpartyId' => null,
                'contactId' => $contactId,
                'contactName' => 'Контакт НДС-' . $suffix,
            ],
        ]);

        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->deleteInvoices($I, [$invoiceId]);
    }

    public function createContactOnlyVatInvoiceWithCounterpartyModuleDisabled(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $contactId = $this->createContact($I, 'Контакт НДС-М-' . $suffix);

        try {
            $I->sendPATCH('/modules/counterparty', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/vat-invoices', [
                'number' => 'СФ-М-' . $suffix,
                'contactId' => $contactId,
                'kind' => 'sale',
                'issuedAt' => '2026-09-05',
                'netAmount' => 10000,
                'vatRate' => 22,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
            $this->deleteInvoices($I, [$invoiceId]);
        } finally {
            $I->sendPATCH('/modules/counterparty', ['enabled' => true]);
        }
    }

    public function createVatInvoiceWithoutRecipientFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-Б-' . bin2hex(random_bytes(4)),
            'kind' => 'sale',
            'issuedAt' => '2026-09-05',
            'netAmount' => 10000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createWithConsistentAmountsSucceeds(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-суммы-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'purchase',
            'issuedAt' => '2026-09-05',
            'netAmount' => 50000,
            'vatRate' => 20,
            'vatAmount' => 10000,
            'grossAmount' => 60000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'netAmount' => 50000,
                'vatAmount' => 10000,
                'grossAmount' => 60000,
            ],
        ]);
    }

    public function createWithInconsistentVatAmountFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-разн1-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => 10000,
            'vatRate' => 22,
            'vatAmount' => 2000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createWithInconsistentGrossAmountFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-разн2-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => 10000,
            'vatRate' => 22,
            'grossAmount' => 10000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createDuplicateNumberFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-дубль-' . $suffix);
        $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'purchase',
            'netAmount' => 1000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function createWithUnknownCounterpartyFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => 99999999,
            'kind' => 'sale',
            'netAmount' => 1000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function createWithInvalidVatRateFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-ставка-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => 1000,
            'vatRate' => 150,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createWithNegativeAmountFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-минус-' . $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => -100,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function viewReturnsCounterpartyName(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $name = 'ООО Ромашка НДС-' . $suffix;
        $counterpartyId = $this->createCounterparty($I, $name);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->sendGET("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $invoiceId,
                'number' => 'СФ-' . $suffix,
                'counterpartyName' => $name,
            ],
        ]);
    }

    public function viewUnknownReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/vat-invoices/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function listSupportsFilters(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-фильтр-' . $suffix);
        $saleId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $purchaseId = $this->createVatInvoice($I, $suffix . 'П', $counterpartyId, 'purchase', '2026-09-06');

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&kind=purchase');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [['id' => $purchaseId, 'number' => 'СФ-' . $suffix . 'П', 'kind' => 'purchase']],
            ],
        ]);

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&kind=sale&status=draft');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [['id' => $saleId, 'number' => 'СФ-' . $suffix, 'status' => 'draft']],
            ],
        ]);

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&kind=sale&status=paid');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);

        $I->sendGET('/vat-invoices?kind=unknown-kind');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->deleteInvoices($I, [$saleId, $purchaseId]);
    }

    public function listSupportsPagination(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-страницы-' . $suffix);
        $first = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $second = $this->createVatInvoice($I, $suffix . 'Б', $counterpartyId, 'sale');

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&perPage=1&page=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'page' => 1,
                'perPage' => 1,
                'total' => 2,
                'pages' => 2,
                'items' => [['id' => $first, 'number' => 'СФ-' . $suffix]],
            ],
        ]);

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&perPage=1&page=2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'page' => 2,
                'items' => [['id' => $second, 'number' => 'СФ-' . $suffix . 'Б']],
            ],
        ]);

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId . '&perPage=500');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->deleteInvoices($I, [$first, $second]);
    }

    public function listForbiddenForManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/vat-invoices');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function listAllowedForAccountant(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/vat-invoices');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateRecalculatesAmounts(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-правка-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/vat-invoices/{$invoiceId}", [
            'number' => 'СФ-' . $suffix . '-И',
            'netAmount' => 20000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'number' => 'СФ-' . $suffix . '-И',
                'netAmount' => 20000,
                'vatAmount' => 4400,
                'grossAmount' => 24400,
                'status' => 'draft',
            ],
        ]);
    }

    public function updateNumberToExistingFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-занятый-' . $suffix);
        $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $invoiceId = $this->createVatInvoice($I, $suffix . 'В', $counterpartyId, 'sale');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/vat-invoices/{$invoiceId}", ['number' => 'СФ-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function updateWithSameNumberSucceeds(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-свойномер-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/vat-invoices/{$invoiceId}", [
            'number' => 'СФ-' . $suffix,
            'netAmount' => 15000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUnknownReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/vat-invoices/99999999', ['netAmount' => 1000]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function issueChangesStatus(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-выставлен-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->sendPOST("/vat-invoices/{$invoiceId}/issue");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'issued']]);

        $I->sendPOST("/vat-invoices/{$invoiceId}/issue");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function payIssuedInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-оплачен-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $this->issue($I, $invoiceId);

        $I->sendPOST("/vat-invoices/{$invoiceId}/pay");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid']]);

        $I->sendPOST("/vat-invoices/{$invoiceId}/pay");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function payDraftInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-невыставлен-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->sendPOST("/vat-invoices/{$invoiceId}/pay");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function cancelDraftInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-отменён-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->sendPOST("/vat-invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);

        $I->sendPOST("/vat-invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function cancelPaidInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-неотменить-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $this->issue($I, $invoiceId);
        $I->sendPOST("/vat-invoices/{$invoiceId}/pay");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/vat-invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function updatePaidInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-неизменен-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $this->issue($I, $invoiceId);
        $I->sendPOST("/vat-invoices/{$invoiceId}/pay");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/vat-invoices/{$invoiceId}", ['netAmount' => 1]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function updateCancelledInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-отменаправка-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $I->sendPOST("/vat-invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/vat-invoices/{$invoiceId}", ['netAmount' => 1]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteHidesInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-удалён-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');

        $I->sendDELETE("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/vat-invoices?counterpartyId=' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);
    }

    public function deleteUnknownReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/vat-invoices/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function restoreBringsInvoiceBack(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-восстановлен-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $I->sendDELETE("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/vat-invoices/{$invoiceId}/restore");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['restored' => true]]);

        $I->sendGET("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function numberOfDeletedInvoiceCannotBeReused(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент НДС-номерзанят-' . $suffix);
        $invoiceId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale');
        $I->sendDELETE("/vat-invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'netAmount' => 1000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function reportCountsIssuedInvoices(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'ООО Книга НДС ' . $suffix);
        $saleId = $this->createVatInvoice($I, $suffix, $counterpartyId, 'sale', '2026-09-10', 10000, 22);
        $purchaseId = $this->createVatInvoice($I, $suffix . 'П', $counterpartyId, 'purchase', '2026-09-11', 50000, 20);
        $draftId = $this->createVatInvoice($I, $suffix . 'Ч', $counterpartyId, 'sale', '2026-09-12', 70000, 22);
        $this->issue($I, $saleId);
        $this->issue($I, $purchaseId);

        $I->sendGET('/reports/vat?from=' . self::FROM . '&to=' . self::TO);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'period' => ['from' => self::FROM, 'to' => self::TO],
                'currency' => 'RUB',
                'sales' => [
                    'count' => 1,
                    'netAmount' => 10000,
                    'vatAmount' => 2200,
                    'grossAmount' => 12200,
                    'byRate' => [
                        ['vatRate' => 22, 'count' => 1, 'netAmount' => 10000, 'vatAmount' => 2200, 'grossAmount' => 12200],
                    ],
                    'byCounterparty' => [
                        [
                            'counterpartyId' => $counterpartyId,
                            'counterpartyName' => 'ООО Книга НДС ' . $suffix,
                            'count' => 1,
                            'netAmount' => 10000,
                            'vatAmount' => 2200,
                            'grossAmount' => 12200,
                        ],
                    ],
                ],
                'purchases' => [
                    'count' => 1,
                    'netAmount' => 50000,
                    'vatAmount' => 10000,
                    'grossAmount' => 60000,
                    'byRate' => [
                        ['vatRate' => 20, 'count' => 1, 'netAmount' => 50000, 'vatAmount' => 10000, 'grossAmount' => 60000],
                    ],
                ],
                'payableVat' => 7800,
            ],
        ]);

        // черновик в книгу не попадает
        $I->dontSeeResponseContainsJson(['data' => ['sales' => ['count' => 2]]]);
        $I->dontSeeResponseContainsJson(['data' => ['sales' => ['byRate' => [['netAmount' => 70000]]]]]);

        $this->deleteInvoices($I, [$saleId, $purchaseId, $draftId]);
    }

    public function reportCountsTransactions(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 12200,
            'date' => '2026-09-15',
            'vatRate' => 20,
            'vatIncluded' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 10000,
            'date' => '2026-09-16',
            'vatRate' => 22,
            'vatIncluded' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $expenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/reports/vat?from=' . self::FROM . '&to=' . self::TO);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'byTransactions' => [
                    'sales' => [
                        'count' => 1,
                        'netAmount' => 10167,
                        'vatAmount' => 2033,
                        'grossAmount' => 12200,
                    ],
                    'purchases' => [
                        'count' => 1,
                        'netAmount' => 10000,
                        'vatAmount' => 2200,
                        'grossAmount' => 12200,
                    ],
                ],
            ],
        ]);

        $I->sendDELETE("/transactions/{$incomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$expenseId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function reportValidatesPeriod(ApiTester $I): void
    {
        $I->sendGET('/reports/vat?from=' . self::TO . '&to=' . self::FROM);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/vat?from=' . self::FROM);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/vat?from=01.09.2026&to=' . self::TO);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function reportForbiddenForManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/reports/vat?from=' . self::FROM . '&to=' . self::TO);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function reportAllowedForAccountant(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/reports/vat?from=' . self::FROM . '&to=' . self::TO);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createContact(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Кошелёк НДС-' . bin2hex(random_bytes(2)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createVatInvoice(
        ApiTester $I,
        string $suffix,
        int $counterpartyId,
        string $kind,
        string $issuedAt = '2026-09-05',
        int $netAmount = 10000,
        int $vatRate = 22,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => $kind,
            'issuedAt' => $issuedAt,
            'netAmount' => $netAmount,
            'vatRate' => $vatRate,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function issue(ApiTester $I, int $invoiceId): void
    {
        $I->sendPOST("/vat-invoices/{$invoiceId}/issue");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * @param list<int> $invoiceIds
     */
    private function deleteInvoices(ApiTester $I, array $invoiceIds): void
    {
        foreach ($invoiceIds as $invoiceId) {
            $I->sendDELETE("/vat-invoices/{$invoiceId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
