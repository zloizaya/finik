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

final class DealItemsCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];
    }

    public function itemsRecalculateDealAmountAndVat(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $pipeline = $this->defaultDealPipeline($I);
        $dealId = $this->createDeal($I, (int) $pipeline['id'], (int) $pipeline['stages']['Квалификация']);

        $I->sendGET('/deals/' . $dealId . '/items');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => []]);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Услуга',
            'quantity' => '2.5',
            'price' => 10000,
            'unit' => 'ч',
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'Услуга',
                'quantity' => '2.5',
                'price' => 10000,
                'amount' => 25000,
                'vatRate' => 20,
                'vatAmount' => 4167,
            ],
        ]);
        $itemId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 25000]]);

        $I->sendPATCH('/deals/' . $dealId . '/items/' . $itemId, ['quantity' => '3']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['quantity' => '3', 'amount' => 30000, 'vatAmount' => 5000]]);

        $I->sendPUT('/deals/' . $dealId . '/items', [
            'items' => [
                ['name' => 'Товар A', 'quantity' => '1', 'price' => 5000],
                ['name' => 'Товар B', 'quantity' => '2', 'price' => 7000, 'vatRate' => 10],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['name' => 'Товар A', 'amount' => 5000],
                ['name' => 'Товар B', 'amount' => 14000, 'vatAmount' => 1273],
            ],
        ]);
        $replacementItemId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['amount' => 19000]]);

        $I->sendDELETE('/deals/' . $dealId . '/items/' . $replacementItemId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function invalidQuantityRejected(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $pipeline = $this->defaultDealPipeline($I);
        $dealId = $this->createDeal($I, (int) $pipeline['id'], (int) $pipeline['stages']['Квалификация']);

        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Некорректно',
            'quantity' => '0',
            'price' => 100,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function createDeal(ApiTester $I, int $pipelineId, int $stageId): int
    {
        $I->sendPOST('/deals', [
            'title' => 'Сделка с позициями ' . bin2hex(random_bytes(4)),
            'pipelineId' => $pipelineId,
            'stageId' => $stageId,
            'amount' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->dealIds[] = $dealId;

        return $dealId;
    }
}
