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

use function bin2hex;
use function random_bytes;

/**
 * Привязка счёта к сделке (`invoices.deal_id`) и попадание счёта в ленту.
 */
final class InvoiceDealLinkCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->invoiceIds as $invoiceId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/invoices/' . $invoiceId);
        }
        $this->invoiceIds = [];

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

    public function invoiceCanBeLinkedAndUnlinkedFromDeal(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $dealId = $this->createDeal($I, ['title' => 'Счёт сделки ' . $suffix]);
        $this->dealIds[] = $dealId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Счёт контрагент ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $number = 'DEAL-INV-' . $suffix;
        $I->sendPOST('/invoices', [
            'number' => $number,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-11-01',
            'dueAt' => '2026-11-30',
            'amount' => 300_000,
            'dealId' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['number' => $number, 'dealId' => $dealId]]);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $invoiceId, 'dealId' => $dealId]]);

        $I->sendGET('/deals/' . $dealId . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'counts' => ['invoices' => 1],
                'invoices' => [['type' => 'invoice', 'id' => $invoiceId, 'dealId' => $dealId]],
            ],
        ]);

        // Снять привязку.
        $I->sendPATCH('/invoices/' . $invoiceId, ['dealId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['dealId' => null]]);

        $I->sendGET('/deals/' . $dealId . '/feed');
        $I->seeResponseContainsJson(['data' => ['counts' => ['invoices' => 0]]]);
    }
}
