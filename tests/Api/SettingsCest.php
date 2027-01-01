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

final readonly class SettingsCest
{
    public function indexListsAllSettings(ApiTester $I): void
    {
        $I->sendGET('/settings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->seeResponseContainsJson([
            'data' => [
                ['key' => 'vat.rate', 'type' => 'int', 'default' => 22],
                ['key' => 'currency.default', 'type' => 'string', 'default' => 'RUB'],
                ['key' => 'export.format', 'type' => 'string', 'default' => 'csv'],
            ],
        ]);
    }

    public function viewReturnsDefaultValue(ApiTester $I): void
    {
        $I->sendGET('/settings/vat.rate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'key' => 'vat.rate',
                'default' => 22,
                'value' => 22,
            ],
        ]);
    }

    public function viewUnknownKeyReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/settings/unknown.key');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateOverridesValueAndResetRestoresDefault(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/settings/export.format');
        $I->seeResponseContainsJson(['data' => ['value' => 'csv']]);

        $I->sendPATCH('/settings/export.format', ['value' => 'json']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'export.format', 'value' => 'json']]);

        $I->sendGET('/settings/export.format');
        $I->seeResponseContainsJson(['data' => ['value' => 'json']]);

        $I->sendDELETE('/settings/export.format');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'export.format', 'value' => 'csv']]);

        $I->sendGET('/settings/export.format');
        $I->seeResponseContainsJson(['data' => ['value' => 'csv']]);
    }

    public function updateUnknownKeyReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/unknown.key', ['value' => 'x']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateInvalidValueFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/settings/vat.rate', ['value' => -1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPATCH('/settings/vat.rate', ['value' => 101]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/settings/vat.rate', ['value' => 'abc']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/settings/currency.default', ['value' => 'rub']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/settings/export.format', ['value' => 'xml']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/settings/vat.rate', ['value' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateVatRateZeroIsStoredAndReturnedAsZero(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/settings/vat.rate', ['value' => 0]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'vat.rate', 'value' => 0]]);

        $I->sendGET('/settings/vat.rate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'vat.rate', 'value' => 0]]);

        $I->sendGET('/settings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['key' => 'vat.rate', 'value' => 0]]]);

        $I->sendDELETE('/settings/vat.rate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'vat.rate', 'value' => 22]]);
    }

    public function updateIntegersAsNumbers(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/settings/vat.rate', ['value' => 18]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['key' => 'vat.rate', 'value' => 18]]);

        $I->sendDELETE('/settings/vat.rate');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function exportUsesConfiguredFormat(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/export.format', ['value' => 'json']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/json; charset=utf-8');

        $I->sendDELETE('/settings/export.format');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateMissingValueFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/vat.rate', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function crmManagerDealScopeSettingDefaultsToDisabledAndValidates(ApiTester $I): void
    {
        $I->sendGET('/settings/crm.managers_see_only_own_deals');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'key' => 'crm.managers_see_only_own_deals',
                'label' => 'Менеджеры видят только свои сделки',
                'type' => 'string',
                'default' => '0',
                'value' => '0',
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/crm.managers_see_only_own_deals', ['value' => '1']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '1']]);

        $I->sendPATCH('/settings/crm.managers_see_only_own_deals', ['value' => 'true']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/settings/crm.managers_see_only_own_deals');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '0']]);

        // Manager не имеет доступа к общим настройкам.
        $I->sendPOST('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $managerToken = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($managerToken);

        $I->sendGET('/settings/crm.managers_see_only_own_deals');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/settings/crm.managers_see_only_own_deals', ['value' => '1']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAsAdmin($I));
    }

    public function documentStampSignatureSettingDefaultsToEnabledAndValidates(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/settings/documents.stamp_signature');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'key' => 'documents.stamp_signature',
                'label' => 'Печать и подпись в документах',
                'type' => 'string',
                'default' => '1',
                'value' => '1',
            ],
        ]);

        $I->sendPATCH('/settings/documents.stamp_signature', ['value' => '0']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '0']]);

        $I->sendPATCH('/settings/documents.stamp_signature', ['value' => '1']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '1']]);

        $I->sendPATCH('/settings/documents.stamp_signature', ['value' => 'true']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/settings/documents.stamp_signature');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '1']]);

        $I->sendPOST('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $managerToken = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($managerToken);

        $I->sendGET('/settings/documents.stamp_signature');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/settings/documents.stamp_signature', ['value' => '1']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAsAdmin($I));
    }

    private function loginAsAdmin(ApiTester $I): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}