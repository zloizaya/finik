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

use function is_array;
use function json_decode;

/**
 * Справочник валют: CRUD, usageCount, селект /currency/codes и RBAC.
 */
final class CurrencyDirectoryCest
{
    private const TEST_CODE = 'XTS';

    public function _before(ApiTester $I): void
    {
        $this->deleteCurrency($I, self::TEST_CODE);
    }

    public function _after(ApiTester $I): void
    {
        $this->deleteCurrency($I, self::TEST_CODE);
    }

    public function directoryListsCurrenciesWithUsage(ApiTester $I): void
    {
        $I->sendGET('/currencies');
        $I->seeResponseCodeIs(HttpCode::OK);

        $rub = $this->findCurrency($I, 'RUB');
        $I->assertNotNull($rub);
        $I->assertSame(2, $rub['minorUnits']);
        $I->assertTrue($rub['isActive']);
        $I->assertGreaterThan(0, $rub['usageCount']);
    }

    public function baseCurrencyDirectoryIsSeededInProductionPath(ApiTester $I): void
    {
        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach (['RUB', 'USD', 'EUR', 'CNY', 'KZT', 'BYN', 'UAH', 'TRY', 'AED', 'GBP', 'CHF', 'JPY', 'KWD'] as $code) {
            $I->assertNotNull($this->findCode($I, $code), "Валюта {$code} отсутствует в базовом справочнике");
        }
    }

    public function codesExposeOnlyActiveCurrencies(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currencies', [
            'code' => self::TEST_CODE,
            'name' => 'Тестовая валюта',
            'symbol' => 'T',
            'minorUnits' => 3,
            'sortOrder' => 999,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);

        $rub = $this->findCode($I, 'RUB');
        $I->assertNotNull($rub);
        $I->assertTrue($rub['isDefault']);

        $jpy = $this->findCode($I, 'JPY');
        $I->assertNotNull($jpy);
        $I->assertSame(0, $jpy['minorUnits']);

        $test = $this->findCode($I, self::TEST_CODE);
        $I->assertNotNull($test);
        $I->assertSame(3, $test['minorUnits']);
        $I->assertFalse($test['isDefault']);

        $I->sendPATCH('/currencies/' . self::TEST_CODE, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNull($this->findCode($I, self::TEST_CODE));

        // Активные и все валюты различаются фильтром `active`.
        $I->sendGET('/currencies?active=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNull($this->findCurrency($I, self::TEST_CODE));

        $I->sendGET('/currencies?active=false');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNotNull($this->findCurrency($I, self::TEST_CODE));
    }

    public function createUpdateAndDeleteCurrency(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currencies', [
            'code' => 'xts',
            'name' => 'Тестовая валюта',
            'symbol' => 'T',
            'minorUnits' => 1,
            'isActive' => true,
            'sortOrder' => 500,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'code' => self::TEST_CODE,
                'name' => 'Тестовая валюта',
                'symbol' => 'T',
                'minorUnits' => 1,
                'isActive' => true,
                'sortOrder' => 500,
                'usageCount' => 0,
            ],
        ]);

        // Дубликат кода — конфликт.
        $I->sendPOST('/currencies', ['code' => self::TEST_CODE, 'name' => 'Дубликат']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/currencies/' . self::TEST_CODE, [
            'name' => 'Тестовая валюта (обновлена)',
            'symbol' => null,
            'minorUnits' => 4,
            'isActive' => false,
            'sortOrder' => 501,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'code' => self::TEST_CODE,
                'name' => 'Тестовая валюта (обновлена)',
                'symbol' => null,
                'minorUnits' => 4,
                'isActive' => false,
                'sortOrder' => 501,
            ],
        ]);

        // Код неизменяем.
        $I->sendPATCH('/currencies/' . self::TEST_CODE, ['code' => 'XTX']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/currencies/' . self::TEST_CODE);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/currencies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNull($this->findCurrency($I, self::TEST_CODE));
    }

    public function usedCurrencyCannotBeDeleted(ApiTester $I): void
    {
        $I->sendDELETE('/currencies/RUB');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/currencies/QQQ');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/currencies', ['code' => '12', 'name' => 'Плохой код']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function rolesAndAuthentication(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/currencies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/currencies', ['code' => 'XTS', 'name' => 'Менеджер']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/currencies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/currencies', ['code' => 'XTS', 'name' => 'Бухгалтер']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/currencies/XTS');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated('invalid-token');
        $I->sendGET('/currency/codes');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findCurrency(ApiTester $I, string $code): ?array
    {
        $data = json_decode($I->grabResponse(), true);
        $items = is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [];

        foreach ($items as $item) {
            if (is_array($item) && ($item['code'] ?? null) === $code) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findCode(ApiTester $I, string $code): ?array
    {
        $data = json_decode($I->grabResponse(), true);
        $items = is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [];

        foreach ($items as $item) {
            if (is_array($item) && ($item['code'] ?? null) === $code) {
                return $item;
            }
        }

        return null;
    }

    private function deleteCurrency(ApiTester $I, string $code): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/currencies/' . $code);
    }
}
