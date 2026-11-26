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

/**
 * Тесты опасной операции очистки базы данных.
 *
 * Успешная очистка здесь не выполняется: она уничтожила бы данные,
 * нужные остальным API-тестам. Полный сценарий проверяется на отдельной БД.
 */
final readonly class SettingsSecurityCest
{
    private const PATH = '/settings/security/purge';

    public function unauthorizedReturns401(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->deleteHeader('Cookie');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(self::PATH, ['confirmation' => 'УДАЛИТЬ']);

        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function missingConfirmationReturns422(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(self::PATH, []);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function wrongConfirmationReturns422(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(self::PATH, ['confirmation' => 'УДАЛИТЬ']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function managerReturns403(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(self::PATH, ['confirmation' => 'УДАЛИТЬ ВСЕ ДАННЫЕ']);

        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
