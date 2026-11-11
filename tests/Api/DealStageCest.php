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
 * Стадии: CRUD, reorder, группы «Успех»/«Провал» и пересчёт сделок.
 */
final class DealStageCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $pipelineIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->pipelineIds as $pipelineId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-pipelines/' . $pipelineId);
        }
        $this->pipelineIds = [];
    }

    public function stageGroupChangeRecalculatesDealStatus(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $stageId = $pipeline['stages']['Новый лид'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals', ['stageId' => $stageId, 'perPage' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $dealId);

        $I->sendPATCH('/deal-stages/' . $stageId, ['group' => 'won']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $stageId, 'group' => 'won']]);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['status' => 'won', 'stage' => ['group' => 'won']]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.closedAt');

        $I->sendPATCH('/deal-stages/' . $stageId, ['group' => 'lost']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['status' => 'lost']]);

        // Возвращаем демо-стадию в исходное состояние.
        $I->sendPATCH('/deal-stages/' . $stageId, ['group' => 'open']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['status' => 'open', 'closedAt' => null]]);
    }

    public function createAndReorderStages(ApiTester $I): void
    {
        $pipeline = $this->createDealPipeline($I, 'Стадии ' . bin2hex(random_bytes(4)));
        $this->pipelineIds[] = $pipeline['id'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Квалификация',
            'color' => '#3B82F6',
            'group' => 'open',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['name' => 'Квалификация', 'group' => 'open', 'color' => '#3B82F6']]);
        $firstStageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Успех',
            'group' => 'won',
            'color' => '#22C55E',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $wonStageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        // Дубликат имени и невалидные поля.
        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Квалификация',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Плохой цвет',
            'color' => 'blue',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Плохая группа',
            'group' => 'archive',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => 99_999_999,
            'name' => 'Нет воронки',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-stages/' . $firstStageId, [
            'name' => 'Квалификация+',
            'color' => '#8B5CF6',
            'sortOrder' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['name' => 'Квалификация+', 'color' => '#8B5CF6', 'sortOrder' => 5],
        ]);

        $I->sendPOST('/deal-stages/reorder', [
            'pipelineId' => $pipeline['id'],
            'stageIds' => [$wonStageId, $firstStageId, $pipeline['newStageId']],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $wonStageId, 'sortOrder' => 0],
                ['id' => $firstStageId, 'sortOrder' => 1],
                ['id' => $pipeline['newStageId'], 'sortOrder' => 2],
            ],
        ]);

        $I->sendPOST('/deal-stages/reorder', [
            'pipelineId' => $pipeline['id'],
            'stageIds' => [$wonStageId],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/deal-pipelines/' . $pipeline['id']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->pipelineIds = [];
    }

    public function usedAndLastStageCannotBeDeleted(ApiTester $I): void
    {
        $default = $this->defaultDealPipeline($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/deal-stages/' . $default['stages']['Новый лид']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $pipeline = $this->createDealPipeline($I, 'Одна стадия ' . bin2hex(random_bytes(4)));
        $this->pipelineIds[] = $pipeline['id'];

        $I->sendDELETE('/deal-stages/' . $pipeline['newStageId']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipeline['id'],
            'name' => 'Вторая',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendDELETE('/deal-stages/' . $pipeline['newStageId']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/deal-pipelines/' . $pipeline['id']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->pipelineIds = [];
    }
}
