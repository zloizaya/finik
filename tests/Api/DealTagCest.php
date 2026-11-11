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

use function array_diff;
use function array_map;
use function array_values;
use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Справочник тегов: CRUD, reorder, usageCount, привязка к сделке и 409.
 */
final class DealTagCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $tagIds = [];

    /** @var list<int> */
    private array $dealIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->tagIds as $tagId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-tags/' . $tagId);
        }
        $this->tagIds = [];
    }

    public function createUpdateAndDeleteTag(ApiTester $I): void
    {
        $name = 'Тег ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deal-tags', ['name' => $name, 'color' => '#ABCDEF']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => ['name' => $name, 'color' => '#ABCDEF', 'isActive' => true, 'usageCount' => 0],
        ]);
        $tagId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->tagIds[] = $tagId;

        $I->sendPOST('/deal-tags', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/deal-tags', ['name' => 'Плохой тег ' . bin2hex(random_bytes(2)), 'color' => '#12345']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-tags/' . $tagId, [
            'name' => $name . ' v2',
            'color' => '',
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => $name . ' v2', 'color' => null, 'isActive' => false]]);

        $I->sendGET('/deal-tags');
        $I->seeResponseContainsJson(['data' => [['id' => $tagId, 'isActive' => false]]]);

        $I->sendDELETE('/deal-tags/' . $tagId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->tagIds = [];
    }

    public function tagUsageBlocksDeleteUntilDetached(ApiTester $I): void
    {
        $name = 'Используемый ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-tags', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $tagId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->tagIds[] = $tagId;

        $dealId = $this->createDeal($I, ['tags' => [$tagId]]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deal-tags');
        $I->seeResponseContainsJson(['data' => [['id' => $tagId, 'usageCount' => 1]]]);

        $I->sendDELETE('/deal-tags/' . $tagId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Отвязываем тег от сделки — теперь удаление разрешено.
        $I->sendPATCH('/deals/' . $dealId, ['tags' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['tags' => []]]);

        $I->sendDELETE('/deal-tags/' . $tagId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->tagIds = [];
    }

    public function reorderTagsRequiresFullList(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(3));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deal-tags', ['name' => 'Порядок A ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $firstId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->tagIds[] = $firstId;

        $I->sendPOST('/deal-tags', ['name' => 'Порядок B ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $secondId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->tagIds[] = $secondId;

        $I->sendGET('/deal-tags');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $originalIds = array_map(
            static fn(array $tag): int => (int) ($tag['id'] ?? 0),
            is_array($decoded['data'] ?? null) ? $decoded['data'] : [],
        );

        $reordered = [$secondId, $firstId, ...array_values(array_diff($originalIds, [$firstId, $secondId]))];

        $I->sendPOST('/deal-tags/reorder', ['tagIds' => $reordered]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $secondId, 'sortOrder' => 0]]]);

        $I->sendPOST('/deal-tags/reorder', ['tagIds' => [$secondId]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Возвращаем исходный порядок демо-тегов.
        $I->sendPOST('/deal-tags/reorder', ['tagIds' => $originalIds]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function invalidTagRequestsAreRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deal-tags', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-tags/99999999', ['name' => 'Неизвестный']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/deal-tags/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }
}
