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

final readonly class ModulesCest
{
    public function indexIsAvailableToAnyAuthenticatedUser(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/modules');

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson(['key' => 'counterparty', 'core' => false]);
    }

    public function updateIsForbiddenForManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/modules/counterparty', ['enabled' => false]);

        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function coreModuleCannotBeDisabled(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/modules/auth', ['enabled' => false]);

        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['code' => 'core_module']);
    }

    public function unknownModuleReturns404(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/modules/unknown-module', ['enabled' => false]);

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['code' => 'module_not_found']);
    }

    public function disabledModuleRouteReturns404AndCanBeReenabled(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        try {
            $I->sendPATCH('/modules/counterparty', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['key' => 'counterparty', 'enabled' => false]);

            $I->sendGET('/counterparties');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);
        } finally {
            $I->sendPATCH('/modules/counterparty', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendGET('/counterparties');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
