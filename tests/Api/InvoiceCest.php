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
use function is_array;
use function is_int;
use function random_bytes;

/**
 * Тесты модуля Invoice (счета на оплату).
 */
final readonly class InvoiceCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function createInvoiceReturnsCreated(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $walletId = $this->createWallet($I);
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Счёт-' . $suffix);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 500000);

        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'receivable',
                'status' => 'draft',
                'amount' => 500000,
                'paidAmount' => 0,
                'outstanding' => 500000,
            ],
        ]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function createInvoiceWithContract(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Дог-Счёт-' . $suffix);
        $contractId = $this->createContract($I, $suffix, $counterpartyId);
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'contractId' => $contractId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'dueAt' => '2026-03-01',
            'amount' => 100000,
            'currency' => 'RUB',
            'description' => 'По договору',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => [
            'contractId' => $contractId,
            'currency' => 'RUB',
            'dueAt' => '2026-03-01',
        ]]);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/contracts/{$contractId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function createInvoiceRequiresCounterpartyFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-1',
            'counterpartyId' => 99999999,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function createInvoiceDuplicateNumberFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Дубль-Счёт-' . $suffix);
        $walletId = $this->createWallet($I);

        $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'amount' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupAllInvoices($I);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function createInvoiceInvalidInputFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => '',
            'counterpartyId' => 'abc',
            'kind' => 'bogus',
            'issuedAt' => 'не-дата',
            'amount' => -5,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createInvoicePayableKind(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Вх-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'payable', 300000);

        $I->seeResponseContainsJson(['data' => ['kind' => 'payable']]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function viewReturnsInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Просмотр-Счёт-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 200000);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $invoiceId,
                'counterpartyId' => $counterpartyId,
                'counterpartyName' => 'Контрагент Просмотр-Счёт-' . $suffix,
            ],
        ]);

        $I->sendGET('/invoices/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function updateChangesDetails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Изм-Счёт-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPATCH("/invoices/{$invoiceId}", [
            'amount' => 900000,
            'dueAt' => '2026-12-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 900000, 'dueAt' => '2026-12-31']]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function updateEmptyBodyFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Пусто-Счёт-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPATCH("/invoices/{$invoiceId}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function updateDuplicateNumberFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ДубльИзмен-' . $suffix);
        $walletId = $this->createWallet($I);

        $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);
        $second = $this->createInvoice($I, $suffix . 'b', $counterpartyId, 'receivable', 100000);

        $I->sendPATCH("/invoices/{$second}", ['number' => 'СЧ-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $second, $walletId);
        $this->cleanupAllInvoices($I);
    }

    public function updateCancelledInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ОтмИзмен-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH("/invoices/{$invoiceId}", ['amount' => 200000]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function sendSetsStatusSent(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Выст-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function sendCancelledFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ОтмВыст-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function cancelSetsStatusCancelled(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Отмена-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);

        $I->sendPOST("/invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function partialPaymentMarksPartiallyPaid(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Частич-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 400000, $walletId);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'partially_paid',
                'paidAmount' => 400000,
                'outstanding' => 600000,
            ],
        ]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function paymentCreatedIncomeTransaction(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Транзак-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 500000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 500000, $walletId);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'type' => 'income',
            'amount' => 500000,
            'walletId' => $walletId,
        ]]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function payablePaymentCreatesExpense(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Расх-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'payable', 700000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 700000, $walletId);

        $I->sendGET("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['type' => 'expense', 'amount' => 700000]]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function fullPaymentMarksPaid(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Полн-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 1000000, $walletId);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['status' => 'paid', 'paidAmount' => 1000000, 'outstanding' => 0],
        ]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function fullPaymentInPartsMarksPaid(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Части2-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $tx1 = $this->registerPayment($I, $invoiceId, 600000, $walletId);
        $tx2 = $this->registerPayment($I, $invoiceId, 400000, $walletId);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid', 'paidAmount' => 1000000]]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$tx1, $tx2]);
    }

    public function paymentExceedsAmountFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Превыш-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/invoices/{$invoiceId}/payments", [
            'amount' => 150000,
            'walletId' => $walletId,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function paymentOnCancelledInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ОтмПлат-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/invoices/{$invoiceId}/payments", [
            'amount' => 50000,
            'walletId' => $walletId,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function paymentOnPaidInvoiceFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ОплПовт-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 100000, $walletId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/invoices/{$invoiceId}/payments", [
            'amount' => 100000,
            'walletId' => $walletId,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function outstandingReturnsRemaining(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Остат-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 800000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 300000, $walletId);

        $I->sendGET("/invoices/{$invoiceId}/outstanding");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['outstanding' => 500000]]);

        $I->sendGET('/invoices/99999999/outstanding');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function paymentsListReturnsPayments(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Платежи-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $tx1 = $this->registerPayment($I, $invoiceId, 400000, $walletId);
        $tx2 = $this->registerPayment($I, $invoiceId, 600000, $walletId);

        $I->sendGET("/invoices/{$invoiceId}/payments");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['transactionId' => $tx1], ['transactionId' => $tx2]]]);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$tx1, $tx2]);
    }

    public function listSupportsFilters(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент СписокСч-' . $suffix);
        $walletId = $this->createWallet($I);

        $a = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);
        $b = $this->createInvoice($I, $suffix . 'pe', $counterpartyId, 'payable', 200000);

        $I->sendGET('/invoices?kind=payable');
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->responseData($I));
        $I->assertContains($b, $ids);
        $I->assertNotContains($a, $ids);

        $I->sendGET('/invoices?counterpartyId=' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertCount(2, $this->responseData($I));

        $I->sendGET('/invoices?status=paid');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/invoices?kind=bogus');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/invoices?counterpartyId=99999999');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertCount(0, $this->responseData($I));

        $this->cleanupInvoice($I, $a, null);
        $this->cleanupInvoice($I, $b, null);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function overdueFilterMarksAndReturns(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Просроч-' . $suffix);
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-08-01',
            'dueAt' => '2026-08-31',
            'amount' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/invoices?overdue=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->responseData($I));
        $I->assertContains($invoiceId, $ids);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseContainsJson(['data' => ['status' => 'overdue']]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function counterpartyInvoicesEndpoint(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ЭП-Счёт-' . $suffix);
        $walletId = $this->createWallet($I);

        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendGET("/counterparties/{$counterpartyId}/invoices");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $invoiceId]]]);

        $I->sendGET('/counterparties/99999999/invoices');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function contractInvoicesEndpoint(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ДогСч-' . $suffix);
        $contractId = $this->createContract($I, $suffix, $counterpartyId);
        $walletId = $this->createWallet($I);

        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000, $contractId);

        $I->sendGET("/contracts/{$contractId}/invoices");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $invoiceId]]]);

        $I->sendGET('/contracts/99999999/invoices');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE("/contracts/{$contractId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    public function deleteInvoiceRemovesIt(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент УдСч-' . $suffix);
        $walletId = $this->createWallet($I);

        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 100000);

        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/invoices/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteInvoiceWithPaymentsFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент УдПлат-' . $suffix);
        $walletId = $this->createWallet($I);

        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 500000, $walletId);

        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupInvoice($I, $invoiceId, $walletId, [$txId]);
    }

    public function deletingPaymentTransactionReleasesInvoice(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Отвязка-' . $suffix);
        $walletId = $this->createWallet($I);
        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, 'receivable', 1000000);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $txId = $this->registerPayment($I, $invoiceId, 1000000, $walletId);

        // Удаление операции, оплатившей счёт, должно отвязать платёж
        // и вернуть счёту неоплаченное состояние (иначе счёт с платежом
        // нельзя удалить — 409, а оплата «залипает» навсегда).
        $I->sendDELETE("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['status' => 'sent', 'paidAmount' => 0, 'outstanding' => 1000000],
        ]);

        $I->sendGET("/invoices/{$invoiceId}/payments");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => []]);

        $this->cleanupInvoice($I, $invoiceId, $walletId);
    }

    /**
     * @return array<int, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк Счёт-' . bin2hex(random_bytes(2)), 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createContract(ApiTester $I, string $suffix, int $counterpartyId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createInvoice(
        ApiTester $I,
        string $suffix,
        int $counterpartyId,
        string $kind,
        int $amount,
        ?int $contractId = null,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'contractId' => $contractId,
            'kind' => $kind,
            'issuedAt' => '2026-09-01',
            'amount' => $amount,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function registerPayment(ApiTester $I, int $invoiceId, int $amount, int $walletId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/invoices/{$invoiceId}/payments", [
            'amount' => $amount,
            'walletId' => $walletId,
            'date' => '2026-09-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.transactionId')[0];
    }

    /**
     * Удаляет платежи по счёту, сам счёт и кошелёк.
     *
     * @param list<int> $knownTransactionIds
     */
    private function cleanupInvoice(
        ApiTester $I,
        int $invoiceId,
        ?int $walletId = null,
        array $knownTransactionIds = [],
    ): void {
        foreach ($knownTransactionIds as $txId) {
            if (is_int($txId) && $txId > 0) {
                $I->sendDELETE("/transactions/{$txId}");
                $I->seeResponseCodeIs(HttpCode::OK);
            }
        }

        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        if ($walletId !== null) {
            $I->sendDELETE("/wallets/{$walletId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /** Удаляет все счета без платежей (после конфликтных сценариев). */
    private function cleanupAllInvoices(ApiTester $I): void
    {
        $I->sendGET('/invoices');
        $I->seeResponseCodeIs(HttpCode::OK);
        foreach ($this->responseData($I) as $row) {
            if (is_array($row) && isset($row['id'])) {
                $I->sendDELETE('/invoices/' . (int) $row['id']);
            }
        }
    }
}