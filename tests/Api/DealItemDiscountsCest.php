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

final class DealItemDiscountsCest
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
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($this->invoiceIds as $invoiceId) {
            $I->sendDELETE('/invoices/' . $invoiceId);
        }
        $this->invoiceIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        $this->counterpartyIds = [];
    }

    public function itemDiscountsRecalculateItemsAndDealAmount(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $dealId = $this->createTrackedDeal($I, ['amount' => 0]);

        $I->sendPOST('/deals/' . $dealId . '/items', [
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
                'amount' => 18000,
                'totalAmount' => 18000,
                'vatAmount' => 3000,
            ],
        ]);
        $firstItemId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 18000]]);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар без скидки',
            'quantity' => '1',
            'price' => 5000,
            'vatRate' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 0,
                'subtotal' => 5000,
                'discountAmount' => 0,
                'amount' => 5000,
                'totalAmount' => 5000,
                'vatAmount' => 455,
            ],
        ]);
        $secondItemId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 23000]]);

        $I->sendPATCH('/deals/' . $dealId . '/items/' . $firstItemId, ['discountPercent' => 25]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 25,
                'subtotal' => 20000,
                'discountAmount' => 5000,
                'amount' => 15000,
                'vatAmount' => 2500,
            ],
        ]);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 20000]]);

        $I->sendPATCH('/deals/' . $dealId . '/items/' . $firstItemId, ['discountPercent' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'discountPercent' => 0,
                'discountAmount' => 0,
                'amount' => 20000,
                'vatAmount' => 3333,
            ],
        ]);

        $I->sendPATCH('/deals/' . $dealId . '/items/' . $secondItemId, [
            'quantity' => '2',
            'price' => 5000,
            'discountPercent' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'quantity' => '2',
                'discountPercent' => 10,
                'subtotal' => 10000,
                'discountAmount' => 1000,
                'amount' => 9000,
                'vatAmount' => 818,
            ],
        ]);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 29000]]);

        $I->sendPUT('/deals/' . $dealId . '/items', [
            'items' => [
                [
                    'name' => 'Первый',
                    'quantity' => '3',
                    'price' => 10000,
                    'vatRate' => 20,
                    'discountPercent' => 5,
                ],
                [
                    'name' => 'Второй',
                    'quantity' => '1',
                    'price' => 4000,
                    'vatRate' => 10,
                    'discountPercent' => 50,
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'name' => 'Первый',
                    'discountPercent' => 5,
                    'subtotal' => 30000,
                    'discountAmount' => 1500,
                    'amount' => 28500,
                    'totalAmount' => 28500,
                    'vatAmount' => 4750,
                ],
                [
                    'name' => 'Второй',
                    'discountPercent' => 50,
                    'subtotal' => 4000,
                    'discountAmount' => 2000,
                    'amount' => 2000,
                    'totalAmount' => 2000,
                    'vatAmount' => 182,
                ],
            ],
        ]);
        $replacementFirstId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $replacementSecondId = (int) ($I->grabDataFromResponseByJsonPath('$.data[1].id')[0] ?? 0);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 30500]]);

        $I->sendGET('/deals/' . $dealId . '/items');
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $replacementFirstId, 'name' => 'Первый', 'discountPercent' => 5],
                ['id' => $replacementSecondId, 'name' => 'Второй', 'discountPercent' => 50],
            ],
        ]);

        $I->sendDELETE('/deals/' . $dealId . '/items/' . $replacementFirstId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 2000]]);
    }

    public function invalidDiscountRejected(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $dealId = $this->createTrackedDeal($I, ['amount' => 0]);

        foreach ([-1, 101] as $invalid) {
            $I->sendPOST('/deals/' . $dealId . '/items', [
                'name' => 'Некорректная скидка',
                'quantity' => '1',
                'price' => 10000,
                'discountPercent' => $invalid,
            ]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson([
                'error_data' => [
                    'discountPercent' => ['Скидка должна быть от 0 до 100%.'],
                ],
            ]);
        }

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар',
            'quantity' => '1',
            'price' => 10000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $itemId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        foreach ([-5, 150] as $invalid) {
            $I->sendPATCH('/deals/' . $dealId . '/items/' . $itemId, ['discountPercent' => $invalid]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson([
                'error_data' => [
                    'discountPercent' => ['Скидка должна быть от 0 до 100%.'],
                ],
            ]);
        }

        $I->sendPUT('/deals/' . $dealId . '/items', [
            'items' => [
                [
                    'name' => 'Некорректный replace',
                    'quantity' => '1',
                    'price' => 10000,
                    'discountPercent' => 101,
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function invoiceFromDealCopiesItemDiscounts(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $suffix = bin2hex(random_bytes(4));

        $I->sendPOST('/counterparties', ['name' => 'Контрагент счёта со скидкой ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $dealId = $this->createTrackedDeal($I, [
            'amount' => 0,
            'counterpartyId' => $counterpartyId,
        ]);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар со скидкой 10%',
            'quantity' => '2',
            'price' => 10000,
            'vatRate' => 20,
            'discountPercent' => 10,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар со скидкой 20%',
            'quantity' => '1',
            'price' => 5000,
            'vatRate' => 10,
            'discountPercent' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 22000]]);

        $I->sendPOST('/invoices/from-deal/' . $dealId, ['number' => 'СЧ-СКИДКА-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'amount' => 22000,
                'totalAmount' => 22000,
                'subtotal' => 25000,
                'lineDiscountAmount' => 3000,
                'invoiceDiscountAmount' => 0,
                'vatAmount' => 3364,
                'dealId' => $dealId,
                'counterpartyId' => $counterpartyId,
            ],
        ]);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/invoices/' . $invoiceId . '/items');
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'name' => 'Товар со скидкой 10%',
                    'discountPercent' => 10,
                    'subtotal' => 20000,
                    'discountAmount' => 2000,
                    'amount' => 18000,
                    'vatAmount' => 3000,
                ],
                [
                    'name' => 'Товар со скидкой 20%',
                    'discountPercent' => 20,
                    'subtotal' => 5000,
                    'discountAmount' => 1000,
                    'amount' => 4000,
                    'vatAmount' => 364,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createTrackedDeal(ApiTester $I, array $overrides = []): int
    {
        $dealId = $this->createDeal($I, $overrides);
        $this->dealIds[] = $dealId;

        return $dealId;
    }
}
