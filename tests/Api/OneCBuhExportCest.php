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

final readonly class OneCBuhExportCest
{
    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    public function enterpriseDataReturnsValidXml(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $body = $I->grabResponse();
        $this->assertIsWellFormedXml($body);
    }

    public function enterpriseDataFiltersByTypes(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2026-01-01', 'to' => '2026-01-31', 'types' => 'counterparties']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $body = $I->grabResponse();
        $this->assertIsWellFormedXml($body);
    }

    public function clientBankReturnsText(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export/client-bank', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type');
    }

    public function accountantCanAccess(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function managerForbidden(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function emptyPeriodReturnsFile(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2020-01-01', 'to' => '2020-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $body = $I->grabResponse();
        $this->assertIsWellFormedXml($body);
    }

    public function pushWithoutUrlReturns422(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/1c/push/target1', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function adminCanAccess(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET('/1c/export/enterprise-data', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function assertIsWellFormedXml(string $xml): void
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($doc === false || $errors !== []) {
            $this->fail('XML is not well-formed');
        }
    }
}
