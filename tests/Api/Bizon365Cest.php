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
 * Bizon365: настройки, синхронизация, отчёты и матчинг.
 */
final class Bizon365Cest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        $this->counterpartyIds = [];
    }

    public function settingsAreAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPATCH('/bizon365/settings', [
            'enabled' => true,
            'projectId' => 'project-1',
            'apiToken' => 'test-token',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'enabled' => true,
                'projectId' => 'project-1',
                'tokenConfigured' => true,
            ],
        ]);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/bizon365/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/bizon365/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function testConnectionUsesStub(ApiTester $I): void
    {
        $this->enableIntegration($I);

        $I->sendPOST('/bizon365/settings/test');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'ok' => true,
                'projects' => [
                    ['id' => 'project-1', 'name' => 'Тестовый проект'],
                ],
            ],
        ]);
    }

    public function syncReportsAndMatch(ApiTester $I): void
    {
        $this->enableIntegration($I);

        $I->sendPOST('/bizon365/sync/webinars');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['result' => ['created' => 2, 'total' => 2]]]);

        $I->sendGET('/bizon365/webinars?type=live');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['externalId' => 'web-1']]]]);
        $webinarId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);

        $I->sendPOST('/bizon365/sync/webinars/' . $webinarId . '/viewers');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['result' => ['created' => 1, 'total' => 1]]]);

        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/counterparties', [
            'name' => 'Bizon Test ' . $suffix,
            'email' => 'bizon-viewer@example.com',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/bizon365/sync/orders');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['result' => ['created' => 1, 'total' => 1]]]);

        $I->sendPOST('/bizon365/sync/match');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['result' => ['matched' => 2]]]);

        $I->sendGET('/bizon365/webinars/' . $webinarId . '/viewers');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'email' => 'bizon-viewer@example.com',
                        'finished' => true,
                        'counterpartyId' => $counterpartyId,
                    ],
                ],
            ],
        ]);

        $I->sendGET('/bizon365/counterparty/' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'activity' => ['webinarsAttendedCount' => 1],
                'orders' => [['externalOrderId' => 'order-1', 'amountKopecks' => 150050]],
            ],
        ]);

        $I->sendGET('/bizon365/sync/status');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'enabled' => true,
                'tokenConfigured' => true,
                'counts' => ['webinars' => 2, 'viewers' => 1, 'orders' => 1],
            ],
        ]);
    }

    private function enableIntegration(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPATCH('/bizon365/settings', [
            'enabled' => true,
            'projectId' => 'project-1',
            'apiToken' => 'test-token',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
