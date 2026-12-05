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

final class InvoiceItemsCest
{
    use DealApiTrait;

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

    public function itemsRecalculateInvoiceAmount(ApiTester $I): void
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
                'quantity' => '2.5',
                'amount' => 25000,
                'vatAmount' => 4167,
            ],
        ]);
        $itemId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseContainsJson(['data' => ['amount' => 25000]]);

        $I->sendPATCH('/invoices/' . $invoiceId . '/items/' . $itemId, ['quantity' => '3']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 30000]]);

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseContainsJson(['data' => ['amount' => 30000]]);

        $I->sendDELETE('/invoices/' . $invoiceId . '/items/' . $itemId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function invalidQuantityRejected(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $invoiceId = $this->createInvoice($I);

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Некорректно',
            'quantity' => '0',
            'price' => 100,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }


    public function invoiceFromDealCopiesItems(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/counterparties', ['name' => 'Контрагент счёта из сделки ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/deals', [
            'title' => 'Сделка для счёта ' . $suffix,
            'pipelineId' => (int) $pipeline['id'],
            'stageId' => (int) $pipeline['stages']['Квалификация'],
            'counterpartyId' => $counterpartyId,
            'amount' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар из сделки',
            'quantity' => '2',
            'price' => 15000,
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/invoices/from-deal/' . $dealId, ['number' => 'СЧ-ИЗ-СД-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'amount' => 30000,
                'dealId' => $dealId,
                'counterpartyId' => $counterpartyId,
            ],
        ]);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/invoices/' . $invoiceId . '/items');
        $I->seeResponseContainsJson([
            'data' => [
                ['name' => 'Товар из сделки', 'amount' => 30000, 'vatAmount' => 5000],
            ],
        ]);

        $I->sendDELETE('/deals/' . $dealId);
    }

    private function createInvoice(ApiTester $I): int
    {
        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/counterparties', ['name' => 'Контрагент позиций ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/invoices', [
            'number' => 'СЧ-ПОЗ-' . $suffix,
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
}
