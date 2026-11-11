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
 * Лента сделки: комментарии, связанные задачи и счётчики.
 */
final class DealFeedCest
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

    public function feedAggregatesCommentsAndLinkedTask(ApiTester $I): void
    {
        $dealId = $this->createDeal($I);
        $this->dealIds[] = $dealId;

        $comment = 'Комментарий ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/comments', ['content' => $comment]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['dealId' => $dealId, 'content' => $comment]]);

        $I->sendGET('/deals/' . $dealId . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'tasks' => [],
                'counts' => [
                    'tasks' => 0,
                    'documents' => 0,
                    'invoices' => 0,
                    'comments' => 1,
                ],
                'comments' => [[
                    'type' => 'comment',
                    'dealId' => $dealId,
                    'content' => $comment,
                ]],
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.counts.postings');

        $taskTitle = 'Задача по сделке ' . bin2hex(random_bytes(3));
        $I->sendPOST('/tasks', [
            'title' => $taskTitle,
            'entity_type' => 'deal',
            'entity_id' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->taskIds[] = $taskId;

        $I->sendGET('/deals/' . $dealId . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'counts' => ['tasks' => 1, 'comments' => 1],
                'tasks' => [[
                    'type' => 'task',
                    'id' => $taskId,
                    'title' => $taskTitle,
                    'entityType' => 'deal',
                    'entityId' => $dealId,
                ]],
            ],
        ]);
    }

    public function emptyCommentAndUnknownDealAreRejected(ApiTester $I): void
    {
        $dealId = $this->createDeal($I);
        $this->dealIds[] = $dealId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/comments', ['content' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals/99999999/comments', ['content' => 'Текст']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/deals/99999999/feed');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }
}
