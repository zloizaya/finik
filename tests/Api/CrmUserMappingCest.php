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
use App\Tests\Support\Helper\CrmUserMappingFixture;
use App\Tests\Support\Helper\ImboxAmoConnectionStub;
use Codeception\Util\HttpCode;

/**
 * Сопоставление пользователей amoCRM и Finik (admin-only).
 */
final class CrmUserMappingCest
{
    private const ACCOUNT_ID = 424242;

    public function _before(ApiTester $I): void
    {
        ImboxAmoConnectionStub::configure(['accountId' => self::ACCOUNT_ID]);
        CrmUserMappingFixture::clear(self::ACCOUNT_ID);
    }

    public function _after(ApiTester $I): void
    {
        CrmUserMappingFixture::clear(self::ACCOUNT_ID);
        ImboxAmoConnectionStub::clear();
    }

    public function listIsEmptyWithoutRawUsers(ApiTester $I): void
    {
        $I->sendGET('/crm/amocrm/user-mappings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => []]]);
        $I->seeResponseContainsJson([
            'data' => [
                'users' => [
                    ['email' => 'admin@finik.local', 'roles' => ['admin']],
                ],
            ],
        ]);
    }

    public function listRequiresAdmin(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');

        $I->sendGET('/crm/amocrm/user-mappings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function saveAndClearMapping(ApiTester $I): void
    {
        CrmUserMappingFixture::create(self::ACCOUNT_ID, [
            ['id' => 7001, 'name' => 'Мария Иванова', 'email' => 'maria@example.com'],
        ]);
        $adminId = $this->currentUserId($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => $adminId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'amoUserId' => 7001,
                'amoName' => 'Мария Иванова',
                'amoEmail' => 'maria@example.com',
                'finikUserId' => $adminId,
                'finikUserEmail' => 'admin@finik.local',
            ],
        ]);

        $I->sendGET('/crm/amocrm/user-mappings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'amoUserId' => 7001,
                        'finikUserId' => $adminId,
                        'finikUserEmail' => 'admin@finik.local',
                    ],
                ],
            ],
        ]);

        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['finikUserId' => null]]);

        $I->sendGET('/crm/amocrm/user-mappings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    ['amoUserId' => 7001, 'finikUserId' => null],
                ],
            ],
        ]);
    }

    public function saveValidation(ApiTester $I): void
    {
        CrmUserMappingFixture::create(self::ACCOUNT_ID, [
            ['id' => 7001, 'name' => 'Мария Иванова', 'email' => 'maria@example.com'],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/user-mappings/7001', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => '1']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/crm/amocrm/user-mappings/9999', ['finikUserId' => null]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => 999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function deleteMapping(ApiTester $I): void
    {
        CrmUserMappingFixture::create(self::ACCOUNT_ID, [
            ['id' => 7001, 'name' => 'Мария Иванова', 'email' => 'maria@example.com'],
        ]);
        $adminId = $this->currentUserId($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => $adminId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/crm/amocrm/user-mappings/7001');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendDELETE('/crm/amocrm/user-mappings/7001');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // После удаления raw-пользователь остаётся в списке, но без маппинга.
        $I->sendGET('/crm/amocrm/user-mappings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    ['amoUserId' => 7001, 'finikUserId' => null],
                ],
            ],
        ]);
    }

    public function mutationsRequireAdmin(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/user-mappings/7001', ['finikUserId' => null]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/crm/amocrm/user-mappings/7001');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    private function currentUserId(ApiTester $I): int
    {
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? 0);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
