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
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;

/**
 * Подключение к amoCRM по долгоживущему токену: валидация, маска токена,
 * отсутствие сетевых вызовов при заведомо неверных данных.
 */
final class AmoConnectionCest
{
    public function _after(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));
        $I->sendDELETE('/crm/amocrm/connection');
    }

    public function connectionIsDisconnectedByDefault(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendGET('/crm/amocrm/connection');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'configured' => false,
                'status' => 'disabled',
                'accountId' => null,
            ],
        ]);
    }

    public function invalidSubdomainRejected(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/connection', [
            'subdomain' => 'https://bad domain/amocrm.ru',
            'token' => 'long-lived-token-' . bin2hex(random_bytes(16)),
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function tooShortTokenRejected(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/crm/amocrm/connection', [
            'subdomain' => 'mycompany',
            'token' => 'short',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function oauthSettingsRequireExistingConnection(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendPUT('/crm/amocrm/connection/oauth', [
            'clientId' => 'oauth-client-id',
            'clientSecret' => 'oauth-client-secret',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContains('Сначала подключите amoCRM');
    }

    public function testWithoutCredentialsRejected(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/amocrm/connection/test', []);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function disconnectIsIdempotent(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendDELETE('/crm/amocrm/connection');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['configured' => false]]);

        $I->sendDELETE('/crm/amocrm/connection');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function importRunsRequiresAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('invalid-token');
        $I->sendGET('/crm/amocrm/import/runs');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function importRunsReturnsEmptyList(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendGET('/crm/amocrm/import/runs');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => []]]);
    }

    public function extractRequiresConnection(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendPOST('/crm/amocrm/import/extract');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContains('amoCRM ещё не подключён');
    }

    public function loadRequiresConnection(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsAdmin($I));

        $I->sendPOST('/crm/amocrm/import/load');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContains('amoCRM ещё не подключён');
    }

    public function importLaunchRequiresAdmin(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAsManager($I));

        $I->sendPOST('/crm/amocrm/import/load');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    private function loginAsAdmin(ApiTester $I): string
    {
        return $this->login($I, 'admin@finik.local', 'secret123');
    }

    private function loginAsManager(ApiTester $I): string
    {
        return $this->login($I, 'manager@finik.local', 'mng123');
    }

    private function login(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
