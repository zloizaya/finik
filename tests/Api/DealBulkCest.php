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

use function array_map;
use function bin2hex;
use function random_bytes;

/**
 * Массовые операции: перенос стадии, теги, тип, удаление/восстановление,
 * частичный результат и идемпотентность по `fromStageId`.
 */
final class DealBulkCest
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

    public function bulkMoveTagsTypeDeleteAndRestore(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $fromStage = $pipeline['stages']['Новый лид'];
        $targetStage = $pipeline['stages']['Переговоры'];

        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $dealId = $this->createDeal($I, ['title' => 'Bulk ' . $i . ' ' . bin2hex(random_bytes(3))]);
            $ids[] = $dealId;
            $this->dealIds[] = $dealId;
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/bulk', [
            'action' => 'move_stage',
            'ids' => $ids,
            'stageId' => $targetStage,
            'fromStageId' => $fromStage,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3, 'skipped' => 0, 'errors' => []]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.updated[2].stage.name');

        // Повтор с тем же fromStageId не переводит уже перенесённые сделки.
        $I->sendPOST('/deals/bulk', [
            'action' => 'move_stage',
            'ids' => $ids,
            'stageId' => $targetStage,
            'fromStageId' => $fromStage,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 0, 'skipped' => 3]]);

        $I->sendGET('/deal-tags');
        $tagId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->sendPOST('/deals/bulk', [
            'action' => 'add_tags',
            'ids' => $ids,
            'tagIds' => [$tagId],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3]]);

        $I->sendGET('/deals/' . $ids[0]);
        $I->seeResponseContainsJson(['data' => ['tags' => [['id' => $tagId]]]]);

        $I->sendGET('/deal-types');
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->sendPOST('/deals/bulk', [
            'action' => 'change_type',
            'ids' => $ids,
            'typeId' => $typeId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3]]);

        $I->sendPOST('/deals/bulk', [
            'action' => 'remove_tags',
            'ids' => $ids,
            'tagIds' => [$tagId],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3]]);

        $I->sendPOST('/deals/bulk', ['action' => 'delete', 'ids' => $ids]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3]]);

        $I->sendGET('/deals/' . $ids[0]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/deals/bulk', ['action' => 'restore', 'ids' => $ids]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 3]]);

        $I->sendGET('/deals/' . $ids[0]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function bulkValidatesPayloadAndHandlesMissingIds(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deals/bulk', ['action' => 'archive', 'ids' => [1]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals/bulk', ['action' => 'move_stage', 'ids' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals/bulk', ['action' => 'move_stage', 'ids' => [99999999], 'stageId' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 0, 'skipped' => 1]]);

        $I->sendPOST('/deals/bulk', [
            'action' => 'move_stage',
            'ids' => array_map(static fn(int $i): int => $i + 1, array_fill(0, 201, 0)),
            'stageId' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }
}
