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
use App\Tests\Support\Helper\DemoRateBaseline;
use App\Tests\Support\Helper\CbrRatesStub;
use Codeception\Util\HttpCode;

use function dirname;
use function exec;
use function implode;

/**
 * Тесты модуля валют: ручные курсы, кросс-курс, импорт ЦБ РФ.
 */
final readonly class CurrencyCest
{
    private const RATE_DATE = '2026-09-25';

    public function _before(ApiTester $I): void
    {
        $this->clearRates();
    }

    public function _after(ApiTester $I): void
    {
        (new CbrRatesStub())->clear();
        $this->clearRates();
        // Возвращаем демобазу курсов: валютная транзакция сидов без курса
        // ломает чужие отчёты (LegalEntity-консолидация и т.п.).
        DemoRateBaseline::restore($I);
    }

    public function createManualRate(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => 9250,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'currency' => 'USD',
                'baseCurrency' => 'RUB',
                'rate' => 9250,
                'rateDate' => self::RATE_DATE,
                'source' => 'manual',
            ],
        ]);
    }

    public function createRateIsIdempotent(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => 9250,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $firstId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => 9300,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['id' => $firstId, 'rate' => 9300]]);

        $I->sendGET('/currency/rates?from=USD&to=RUB&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(1, (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0]);
    }

    public function createRateWithoutRateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', ['currency' => 'USD', 'baseCurrency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => 0,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRateWithInvalidCurrencyCodeFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'rus',
            'baseCurrency' => 'RUB',
            'rate' => 9250,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRateWithInvalidDateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => 9250,
            'rateDate' => '25.09.2026',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listRatesWithFilters(ApiTester $I): void
    {
        $this->createUsdRub($I, 9250);
        $this->createEurRub($I, 9900);

        $I->sendGET('/currency/rates?from=USD');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'page' => 1]]);
        $I->seeResponseContainsJson(['data' => ['items' => [['currency' => 'USD', 'rate' => 9250]]]]);

        $I->sendGET('/currency/rates?to=RUB&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2, 'perPage' => 1, 'pages' => 2]]);

        $I->sendGET('/currency/rates?source=manual');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        $I->sendGET('/currency/rates?source=cbr');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);

        $I->sendGET('/currency/rates?date=' . self::RATE_DATE);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);
    }

    public function listRatesWithInvalidFiltersFails(ApiTester $I): void
    {
        $I->sendGET('/currency/rates?from=US');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/currency/rates?date=25-09-2026');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/currency/rates?source=unknown');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listRatesReturnsCrossRate(ApiTester $I): void
    {
        $this->createUsdRub($I, 9250);
        $this->createEurRub($I, 9900);

        $I->sendGET('/currency/rates?from=USD&to=EUR&date=' . self::RATE_DATE);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'conversion' => [
                    'from' => 'USD',
                    'to' => 'EUR',
                    'rate' => 93,
                ],
            ],
        ]);
    }

    public function listRatesConversionIsNullWithoutRate(ApiTester $I): void
    {
        $I->sendGET('/currency/rates?from=USD&to=EUR');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'conversion' => [
                    'from' => 'USD',
                    'to' => 'EUR',
                    'rate' => null,
                ],
            ],
        ]);
    }

    public function viewRate(ApiTester $I): void
    {
        $id = $this->createUsdRub($I, 9250);

        $I->sendGET("/currency/rates/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'currency' => 'USD',
                'baseCurrency' => 'RUB',
                'rate' => 9250,
            ],
        ]);
    }

    public function viewUnknownRateReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/currency/rates/999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateRate(ApiTester $I): void
    {
        $id = $this->createUsdRub($I, 9250);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/currency/rates/{$id}", ['rate' => 9400]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'rate' => 9400]]);

        $I->sendPATCH("/currency/rates/{$id}", ['rate' => -1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateUnknownRateReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/currency/rates/999999', ['rate' => 9400]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteRate(ApiTester $I): void
    {
        $id = $this->createUsdRub($I, 9250);

        $I->sendDELETE("/currency/rates/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/currency/rates/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE("/currency/rates/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function importCbrRates(ApiTester $I): void
    {
        (new CbrRatesStub())->configure([
            ['currency' => 'USD', 'nominal' => 1, 'value' => 90.0],
            ['currency' => 'EUR', 'nominal' => 1, 'value' => 99.0],
            ['currency' => 'JPY', 'nominal' => 100, 'value' => 60.0],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates/import', ['date' => self::RATE_DATE]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'date' => self::RATE_DATE,
                'baseCurrency' => 'RUB',
                'imported' => 3,
                'skipped' => 0,
                'source' => 'cbr',
            ],
        ]);

        $I->sendGET('/currency/rates?from=USD&date=' . self::RATE_DATE);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [[
                    'currency' => 'USD',
                    'baseCurrency' => 'RUB',
                    'rate' => 9000,
                    'rateDate' => self::RATE_DATE,
                    'source' => 'cbr',
                ]],
            ],
        ]);

        // JPY котируется за 100 иен: 60 ₽ / 100 → 60 копеек за 1 иену.
        $I->sendGET('/currency/rates?from=JPY&date=' . self::RATE_DATE);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [[
                    'currency' => 'JPY',
                    'baseCurrency' => 'RUB',
                    'rate' => 60,
                    'rateDate' => self::RATE_DATE,
                    'source' => 'cbr',
                ]],
            ],
        ]);
    }

    public function importCbrRatesFailsWhenBaseCurrencyIsUnavailable(ApiTester $I): void
    {
        (new CbrRatesStub())->configure([
            ['currency' => 'USD', 'nominal' => 1, 'value' => 90.0],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/currency.default', ['value' => 'XZZ']);
        $I->seeResponseCodeIs(HttpCode::OK);

        try {
            $I->sendPOST('/currency/rates/import', ['date' => self::RATE_DATE]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson([
                'status' => 'failed',
                'error_message' => 'Base currency XZZ does not exist or is inactive.',
            ]);
        } finally {
            $I->sendPATCH('/settings/currency.default', ['value' => 'RUB']);
        }
    }

    public function importCbrRatesIsIdempotent(ApiTester $I): void
    {
        (new CbrRatesStub())->configure([
            ['currency' => 'USD', 'nominal' => 1, 'value' => 90.0],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates/import', ['date' => self::RATE_DATE]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1]]);

        $I->sendPOST('/currency/rates/import', ['date' => self::RATE_DATE]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['imported' => 1, 'skipped' => 0]]);

        $I->sendGET('/currency/rates?from=USD&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(1, (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0]);
    }

    public function importCbrRatesWithUnavailableSourceFails(ApiTester $I): void
    {
        (new CbrRatesStub())->configure([]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates/import', ['date' => self::RATE_DATE]);
        $I->seeResponseCodeIs(HttpCode::BAD_GATEWAY);
    }

    public function importCbrRatesWithInvalidDateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates/import', ['date' => '25.09.2026']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function consoleImportCbrWorks(ApiTester $I): void
    {
        (new CbrRatesStub())->configure([
            ['currency' => 'GBP', 'nominal' => 1, 'value' => 120.0],
        ]);

        exec(
            'php ' . dirname(__DIR__, 2) . '/yii currency:import-cbr ' . self::RATE_DATE . ' 2>&1',
            $output,
            $code,
        );
        $I->assertSame(0, $code, implode("\n", $output));
        $I->assertStringContainsString('imported=1', implode("\n", $output));

        $I->sendGET('/currency/rates?from=GBP&date=' . self::RATE_DATE);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [[
                    'currency' => 'GBP',
                    'rate' => 12000,
                    'source' => 'cbr',
                ]],
            ],
        ]);
    }

    public function listRatesRequiresAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('invalid-token');
        $I->sendGET('/currency/rates');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function listRatesForbiddenForManager(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($token);

        $I->sendGET('/currency/rates');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function listRatesAllowedForAccountant(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($token);

        $I->sendGET('/currency/rates');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createUsdRub(ApiTester $I, int $rate): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'rate' => $rate,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createEurRub(ApiTester $I, int $rate): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => 'EUR',
            'baseCurrency' => 'RUB',
            'rate' => $rate,
            'rateDate' => self::RATE_DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function clearRates(): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii currency:rates:clear 2>&1');
    }
}
