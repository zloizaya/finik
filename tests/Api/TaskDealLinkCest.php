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
 * Связь задач с сущностью `deal`: создание, фильтр и валидация пары
 * entity_type/entity_id.
 */
final class TaskDealLinkCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $taskIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->taskIds as $taskId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/tasks/' . $taskId);
        }
        $this->taskIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];
    }

    public function taskCanBeLinkedToDeal(ApiTester $I): void
    {
        $dealId = $this->createDeal($I);
        $this->dealIds[] = $dealId;

        $title = 'Задача сделки ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tasks', [
            'title' => $title,
            'entity_type' => 'deal',
            'entity_id' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'title' => $title,
                'entityType' => 'deal',
                'entityId' => $dealId,
            ],
        ]);
        $taskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->taskIds[] = $taskId;

        $I->sendGET('/tasks', ['entityType' => 'deal', 'entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $taskId, 'entityType' => 'deal', 'entityId' => $dealId]]]);

        $I->sendPATCH('/tasks/' . $taskId, ['entity_type' => 'deal', 'entity_id' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['entityType' => 'deal', 'entityId' => $dealId]]);
    }

    public function incompleteEntityLinkIsRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/tasks', ['title' => 'Только тип', 'entity_type' => 'deal']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/tasks', ['title' => 'Только id', 'entity_id' => 1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }
}
