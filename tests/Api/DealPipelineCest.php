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
use function json_decode;
use function random_bytes;

/**
 * Воронки: CRUD, стадии по умолчанию, auto-won/auto-lost и защита от удаления.
 */
final class DealPipelineCest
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

    public function seededPipelineHasSevenStagesAndAutoWon(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);

        Assert::assertSame('Основная воронка', $pipeline['name']);
        Assert::assertCount(7, $pipeline['stages']);
        Assert::assertSame('won', $pipeline['stageGroups']['Успешно реализовано']);
        Assert::assertSame('lost', $pipeline['stageGroups']['Провалено']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        $seeded = null;
        foreach ((array) ($decoded['data'] ?? []) as $item) {
            if ((int) ($item['id'] ?? 0) === $pipeline['id']) {
                $seeded = $item;
                break;
            }
        }

        Assert::assertIsArray($seeded);
        Assert::assertSame($pipeline['stages']['Успешно реализовано'], $seeded['autoWonStageId']);
        Assert::assertNull($seeded['autoLostStageId']);
        Assert::assertGreaterThanOrEqual(8, $seeded['dealsCount']);
    }

    public function createUpdateAndDeletePipeline(ApiTester $I): void
    {
        $name = 'Воронка ' . bin2hex(random_bytes(4));
        $created = $this->createDealPipeline($I, $name);
        $pipelineId = $created['id'];
        $this->pipelineIds[] = $pipelineId;

        $I->sendGET('/deal-pipelines');
        $I->seeResponseContainsJson([
            'data' => [[
                'id' => $pipelineId,
                'name' => $name,
                'isDefault' => false,
                'stages' => [['name' => 'Новая', 'group' => 'open']],
            ]],
        ]);

        // Дубликат имени.
        $I->sendPOST('/deal-pipelines', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/deal-pipelines/' . $pipelineId, [
            'name' => $name . ' (обновлена)',
            'sortOrder' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => $name . ' (обновлена)', 'sortOrder' => 50]]);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipelineId,
            'name' => 'Успех',
            'group' => 'won',
            'color' => '#22C55E',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $wonStageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/deal-stages', [
            'pipelineId' => $pipelineId,
            'name' => 'Провал',
            'group' => 'lost',
            'color' => '#EF4444',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $lostStageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPATCH('/deal-pipelines/' . $pipelineId, [
            'autoWonStageId' => $wonStageId,
            'autoLostStageId' => $lostStageId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['autoWonStageId' => $wonStageId, 'autoLostStageId' => $lostStageId],
        ]);

        // В auto-won нельзя указать open-стадию.
        $I->sendPATCH('/deal-pipelines/' . $pipelineId, [
            'autoWonStageId' => $created['newStageId'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/deal-pipelines/' . $pipelineId, ['autoWonStageId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['autoWonStageId' => null]]);

        // Переключение воронки по умолчанию и возврат демо-воронки.
        $default = $this->defaultDealPipeline($I);
        $I->sendPATCH('/deal-pipelines/' . $pipelineId, ['isDefault' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isDefault' => true]]);

        $I->sendGET('/deal-pipelines');
        $I->seeResponseContainsJson(['data' => [['id' => $default['id'], 'isDefault' => false]]]);

        $I->sendPATCH('/deal-pipelines/' . $default['id'], ['isDefault' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/deal-pipelines/' . $pipelineId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->pipelineIds = [];
    }

    public function usedAndLastPipelineCannotBeDeleted(ApiTester $I): void
    {
        $default = $this->defaultDealPipeline($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/deal-pipelines/' . $default['id']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function invalidPipelinePayloadIsRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deal-pipelines', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-pipelines', ['name' => 'x', 'autoWonStageId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-pipelines/99999999', ['name' => 'Неизвестная']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/deal-pipelines/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function pipelineCrudIsAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/deal-pipelines', ['name' => 'Воронка менеджера']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
