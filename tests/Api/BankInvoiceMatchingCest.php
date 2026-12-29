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
use App\Tests\Support\Helper\BankStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function dirname;
use function exec;
use function in_array;
use function is_array;
use function random_bytes;
use function random_int;
use function str_pad;
use function strtoupper;
use function substr;

use const STR_PAD_LEFT;

/**
 * Автоматическая оплата счетов по входящим операциям банковской выписки.
 *
 * @group bank
 * @group invoice
 */
final class BankInvoiceMatchingCest
{
    private const DATE = '2026-09-01';

    /** @var list<int> */
    private array $connectionIds = [];

    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $transactionIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAdmin($I);

        foreach ($this->transactionIds as $transactionId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/transactions/' . $transactionId);
        }
        $this->transactionIds = [];

        foreach ($this->invoiceIds as $invoiceId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/invoices/' . $invoiceId);
        }
        $this->invoiceIds = [];

        foreach ($this->connectionIds as $connectionId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/bank/connections/' . $connectionId);
        }
        $this->connectionIds = [];

        foreach ($this->walletIds as $walletId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/wallets/' . $walletId);
        }
        $this->walletIds = [];

        (new BankStub())->clear();
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function fullPaymentMarksInvoicePaidAndResyncIsIdempotent(ApiTester $I): void
    {
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $walletId = $this->createWallet($I);
        $inn = $this->uniqueInn();
        $counterpartyName = 'ООО Покупатель Банк-' . $suffix;
        $counterpartyId = $this->createCounterparty($I, $counterpartyName, $inn);
        $number = 'INV-' . $suffix;
        $invoiceId = $this->createSentInvoice($I, $counterpartyId, $number, 250_000);

        (new BankStub())->configure([
            'operations' => [[
                'operationId' => 'inv-full-' . $suffix,
                'date' => self::DATE,
                'amount' => 250_000,
                'payerName' => $counterpartyName,
                'payerInn' => $inn,
                'paymentPurpose' => 'Оплата по счету №' . $number,
                'currency' => 'RUB',
            ]],
        ]);

        $connectionId = $this->createConnection($I, $walletId);

        $this->sync($I, $connectionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'operationsImported' => 1,
                'operationsSkipped' => 0,
                'matchedInvoices' => 1,
            ],
        ]);

        $this->trackWalletTransactions($I, $walletId);
        $I->assertCount(1, $this->walletTransactions($I, $walletId));

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'paid',
                'paidAmount' => 250_000,
                'outstanding' => 0,
            ],
        ]);

        $I->sendGET("/invoices/{$invoiceId}/payments");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [[
                'invoiceId' => $invoiceId,
                'amount' => 250_000,
                'source' => 'bank',
                'method' => 'bank',
                'status' => 'completed',
            ]],
        ]);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);

        // Повторная синхронизация не импортирует операцию и не создаёт
        // второй платёж/транзакцию.
        $this->sync($I, $connectionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'operationsImported' => 0,
                'operationsSkipped' => 1,
                'matchedInvoices' => 0,
            ],
        ]);

        $I->sendGET("/invoices/{$invoiceId}/payments");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['transactionId' => $transactionId]]]);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data[1]');
        $I->assertCount(1, $this->walletTransactions($I, $walletId));
    }

    public function partialPaymentMarksInvoicePartiallyPaid(ApiTester $I): void
    {
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $walletId = $this->createWallet($I);
        $inn = $this->uniqueInn();
        $counterpartyName = 'ООО Покупатель Частичный-' . $suffix;
        $counterpartyId = $this->createCounterparty($I, $counterpartyName, $inn);
        $number = 'INV-PART-' . $suffix;
        $invoiceId = $this->createSentInvoice($I, $counterpartyId, $number, 1_000_000);

        (new BankStub())->configure([
            'operations' => [[
                'operationId' => 'inv-part-' . $suffix,
                'date' => self::DATE,
                'amount' => 400_000,
                'payerName' => $counterpartyName,
                'payerInn' => $inn,
                'paymentPurpose' => 'Частичная оплата по счёту ' . $number,
                'currency' => 'RUB',
            ]],
        ]);

        $connectionId = $this->createConnection($I, $walletId);

        $this->sync($I, $connectionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'operationsImported' => 1,
                'matchedInvoices' => 1,
            ],
        ]);

        $this->trackWalletTransactions($I, $walletId);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'partially_paid',
                'paidAmount' => 400_000,
                'outstanding' => 600_000,
            ],
        ]);

        $I->sendGET("/invoices/{$invoiceId}/payments");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [[
                'invoiceId' => $invoiceId,
                'amount' => 400_000,
                'source' => 'bank',
                'method' => 'bank',
            ]],
        ]);
    }

    public function ambiguousInvoiceNumbersAreSkipped(ApiTester $I): void
    {
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $walletId = $this->createWallet($I);
        $inn = $this->uniqueInn();
        $counterpartyName = 'ООО Покупатель Неоднозначный-' . $suffix;
        $counterpartyId = $this->createCounterparty($I, $counterpartyName, $inn);
        $numberA = 'INV-A-' . $suffix;
        $numberB = 'INV-B-' . $suffix;
        $invoiceA = $this->createSentInvoice($I, $counterpartyId, $numberA, 150_000);
        $invoiceB = $this->createSentInvoice($I, $counterpartyId, $numberB, 150_000);

        (new BankStub())->configure([
            'operations' => [[
                'operationId' => 'inv-amb-' . $suffix,
                'date' => self::DATE,
                'amount' => 150_000,
                'payerName' => $counterpartyName,
                'payerInn' => $inn,
                'paymentPurpose' => 'Оплата по счетам ' . $numberA . ' и ' . $numberB,
                'currency' => 'RUB',
            ]],
        ]);

        $connectionId = $this->createConnection($I, $walletId);

        $this->sync($I, $connectionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'operationsImported' => 1,
                'matchedInvoices' => 0,
            ],
        ]);

        $this->trackWalletTransactions($I, $walletId);
        $I->assertCount(1, $this->walletTransactions($I, $walletId));

        foreach ([$invoiceA, $invoiceB] as $invoiceId) {
            $I->sendGET("/invoices/{$invoiceId}");
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'sent',
                    'paidAmount' => 0,
                    'outstanding' => 150_000,
                ],
            ]);

            $I->sendGET("/invoices/{$invoiceId}/payments");
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['data' => []]);
        }
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Bank invoice wallet-' . bin2hex(random_bytes(2)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $walletId;

        return $walletId;
    }

    private function createCounterparty(ApiTester $I, string $name, string $inn): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name, 'inn' => $inn]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createSentInvoice(
        ApiTester $I,
        int $counterpartyId,
        string $number,
        int $amount,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => $number,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => self::DATE,
            'amount' => $amount,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->invoiceIds[] = $invoiceId;

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        return $invoiceId;
    }

    private function createConnection(ApiTester $I, int $walletId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $walletId,
            'externalAccountNumber' => substr(bin2hex(random_bytes(10)), 0, 20),
            'displayName' => 'Invoice matching account',
            'isActive' => true,
            'credentials' => [
                'client_id' => 'stub-client-id',
                'client_secret' => 'stub-client-secret',
                'refresh_token' => 'stub-refresh-token',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $connectionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->connectionIds[] = $connectionId;

        return $connectionId;
    }

    private function sync(ApiTester $I, int $connectionId): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => $connectionId,
            'from' => self::DATE,
            'to' => self::DATE,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function walletTransactions(ApiTester $I, int $walletId): array
    {
        $I->sendGET('/transactions?walletId=' . $walletId . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');

        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }

    private function trackWalletTransactions(ApiTester $I, int $walletId): void
    {
        foreach ($this->walletTransactions($I, $walletId) as $transaction) {
            if (!is_array($transaction) || !isset($transaction['id'])) {
                continue;
            }

            $id = (int) $transaction['id'];
            if (!in_array($id, $this->transactionIds, true)) {
                $this->transactionIds[] = $id;
            }
        }
    }

    private function uniqueInn(): string
    {
        return '77' . str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
    }

    private function loginAdmin(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }
}
