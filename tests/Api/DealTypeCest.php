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
 * Справочник типов сделок: CRUD, usageCount и защита используемого типа.
 */
final class DealTypeCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $typeIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->typeIds as $typeId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-types/' . $typeId);
        }
        $this->typeIds = [];
    }

    public function createUpdateDeleteType(ApiTester $I): void
    {
        $name = 'Тип ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/deal-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].usageCount');

        $I->sendPOST('/deal-types', ['name' => $name, 'color' => '#123ABC']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => ['name' => $name, 'color' => '#123ABC', 'isActive' => true, 'usageCount' => 0],
        ]);
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $typeId;

        $I->sendPOST('/deal-types', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/deal-types', ['name' => 'Плохой цвет ' . bin2hex(random_bytes(2)), 'color' => 'red']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-types/' . $typeId, [
            'name' => $name . ' (архив)',
            'color' => '#654321',
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['name' => $name . ' (архив)', 'color' => '#654321', 'isActive' => false],
        ]);

        $I->sendGET('/deal-types');
        $I->seeResponseContainsJson(['data' => [['id' => $typeId, 'isActive' => false]]]);

        $I->sendDELETE('/deal-types/' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->typeIds = [];
    }

    public function usedTypeCannotBeDeleted(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-types');
        $I->seeResponseCodeIs(HttpCode::OK);

        $usedTypeId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $usage = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].usageCount')[0] ?? 0);
        $I->assertGreaterThan(0, $usage);

        $I->sendDELETE('/deal-types/' . $usedTypeId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function invalidTypeRequestsAreRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/deal-types', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/deal-types/99999999', ['name' => 'Неизвестный']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/deal-types/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function typeCrudIsAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/deal-types');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/deal-types', ['name' => 'Тип бухгалтера']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }
}
