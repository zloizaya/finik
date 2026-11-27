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
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Платежи сделки: единая лента invoice_payments и итоги оплаты.
 */
final class DealPaymentsCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $transactionIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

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

        foreach ($this->walletIds as $walletId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/wallets/' . $walletId);
        }
        $this->walletIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];
    }

    public function emptyDealReturnsZeroSummary(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Платежи пусто ' . $suffix);
        $dealId = $this->createDeal($I, [
            'title' => 'Платежи пусто ' . $suffix,
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 1_000_000,
            'counterpartyId' => $counterpartyId,
        ]);
        $this->dealIds[] = $dealId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals/' . $dealId . '/payments');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = $this->decodeData($I);
        Assert::assertSame([], $decoded['items']);
        Assert::assertSame(1_000_000, (int) $decoded['summary']['total']);
        Assert::assertSame(0, (int) $decoded['summary']['paid']);
        Assert::assertSame(1_000_000, (int) $decoded['summary']['remaining']);
        Assert::assertSame(0, (int) $decoded['summary']['paymentsCount']);
        Assert::assertSame([], $decoded['summary']['missingRates']);
    }

    public function paymentIsListedWithSourceAndSummary(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Платежи сделка ' . $suffix);
        $walletId = $this->createWallet($I);
        $dealId = $this->createDeal($I, [
            'title' => 'Платежи сделка ' . $suffix,
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 1_000_000,
            'counterpartyId' => $counterpartyId,
        ]);
        $this->dealIds[] = $dealId;

        $invoiceId = $this->createInvoice($I, $suffix, $counterpartyId, $dealId);
        $transactionId = $this->registerPayment($I, $invoiceId, 400_000, $walletId, '2026-09-10', 'deal');

        $I->sendGET('/deals/' . $dealId . '/payments');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = $this->decodeData($I);
        Assert::assertCount(1, $decoded['items']);
        $payment = $decoded['items'][0];
        Assert::assertSame(400_000, (int) $payment['amount']);
        Assert::assertSame('RUB', $payment['currency']);
        Assert::assertSame('deal', $payment['source']);
        Assert::assertSame('manual', $payment['method']);
        Assert::assertSame('completed', $payment['status']);
        Assert::assertSame($invoiceId, (int) $payment['invoiceId']);
        Assert::assertSame($transactionId, (int) $payment['transactionId']);
        Assert::assertSame('2026-09-10', $payment['paidAt']);
        Assert::assertNotEmpty($payment['createdByName']);

        Assert::assertSame(1_000_000, (int) $decoded['summary']['total']);
        Assert::assertSame(400_000, (int) $decoded['summary']['paid']);
        Assert::assertSame(600_000, (int) $decoded['summary']['remaining']);
        Assert::assertSame(0, (int) $decoded['summary']['overpaid']);
        Assert::assertSame(40.0, (float) $decoded['summary']['progressPercent']);
        Assert::assertSame(1, (int) $decoded['summary']['paymentsCount']);
        Assert::assertSame([], $decoded['summary']['missingRates']);

        $secondTransactionId = $this->registerPayment($I, $invoiceId, 100_000, $walletId, '2026-09-12', 'invoice');
        $I->sendGET('/deals/' . $dealId . '/payments');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = $this->decodeData($I);
        Assert::assertCount(2, $decoded['items']);
        Assert::assertSame('2026-09-12', $decoded['items'][0]['paidAt']);
        Assert::assertSame('invoice', $decoded['items'][0]['source']);
        Assert::assertSame(500_000, (int) $decoded['summary']['paid']);
        Assert::assertSame(500_000, (int) $decoded['summary']['remaining']);
        Assert::assertSame(50.0, (float) $decoded['summary']['progressPercent']);
        Assert::assertSame(2, (int) $decoded['summary']['paymentsCount']);

        // Ссылка на транзакцию нужна для очистки после теста.
        Assert::assertGreaterThan(0, $secondTransactionId);
    }

    public function paymentsOfUnknownDealReturnNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals/99999999/payments');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->counterpartyIds[] = $id;

        return $id;
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Кошелёк Платежи-' . bin2hex(random_bytes(2)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createInvoice(ApiTester $I, string $suffix, int $counterpartyId, int $dealId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'PAY-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-01',
            'amount' => 600_000,
            'dealId' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->invoiceIds[] = $id;

        return $id;
    }

    private function registerPayment(
        ApiTester $I,
        int $invoiceId,
        int $amount,
        int $walletId,
        string $date,
        string $source,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices/' . $invoiceId . '/payments', [
            'amount' => $amount,
            'walletId' => $walletId,
            'date' => $date,
            'method' => 'manual',
            'source' => $source,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->seeResponseContainsJson([
            'data' => [
                'source' => $source,
                'method' => 'manual',
                'status' => 'completed',
            ],
        ]);

        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.transactionId')[0];
        $this->transactionIds[] = $transactionId;

        return $transactionId;
    }

    /**
     * @return array{items: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function decodeData(ApiTester $I): array
    {
        $decoded = json_decode($I->grabResponse(), true);
        $data = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];

        return ['items' => $items, 'summary' => $summary];
    }
}
