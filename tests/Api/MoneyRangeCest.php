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

namespace Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Test\Cest;
use PHPUnit\Framework\Assert;

/**
 * JS-safe диапазон сумм: граница 2^53-1, точность JSON и OA-схема MoneyMinor.
 *
 * Мы НЕ пытаемся записать через API сумму > 2^53 (API её не отклоняет —
 * это известная граница контракта), а фиксируем:
 *  - точность json_decode на целых до 2^53-1;
 *  - потерю точности выше 2^53 (documenting test);
 *  - наличие и границы OA-схемы MoneyMinor в Swagger.
 */
final class MoneyRangeCest
{
    private const JS_SAFE_MAX = 9007199254740991; // 2^53-1

    public function jsonDecodeIsExactUpToJsSafeMax(ApiTester $I): void
    {
        $encoded = (string) self::JS_SAFE_MAX;
        Assert::assertSame(self::JS_SAFE_MAX, json_decode($encoded));
        Assert::assertSame(-self::JS_SAFE_MAX, json_decode('-' . $encoded));
    }

    public function jsonDecodeLosesPrecisionAboveJsSafeMax(): void
    {
        // Documenting test: PHP хранит целые как int64 — integer-форма выше
        // 2^53 остаётся точной. Но любое приведение к float64 (decimal-форма,
        // как в JavaScript-клиенте) теряет точность: 2^53+1.0 округляется до 2^53.
        Assert::assertSame(9007199254740993, json_decode('9007199254740993'));
        Assert::assertSame(9007199254740992.0, json_decode('9007199254740993.0'));
        Assert::assertSame(9007199254740992.0, json_decode('9007199254740992.5'));
    }

    public function swaggerExposesMoneyMinorSchema(ApiTester $I): void
    {
        $I->sendGet('/swagger/json-url');
        $I->seeResponseCodeIsSuccessful();
        $I->seeResponseContainsJson(['components' => ['schemas' => ['MoneyMinor' => []]]]);

        $spec = json_decode($I->grabResponse(), true);
        $schema = $spec['components']['schemas']['MoneyMinor'] ?? null;
        Assert::assertNotNull($schema, 'MoneyMinor schema missing');
        Assert::assertSame('integer', $schema['type'] ?? null);
        Assert::assertSame(self::JS_SAFE_MAX, $schema['maximum'] ?? null);
        Assert::assertSame(-self::JS_SAFE_MAX, $schema['minimum'] ?? null);
    }

    public function moneyFieldsReferenceMoneyMinor(ApiTester $I): void
    {
        $I->sendGet('/swagger/json-url');
        $I->seeResponseCodeIsSuccessful();
        $spec = json_decode($I->grabResponse(), true);

        // Ключевые денежные request-body ссылаются на MoneyMinor (ручной обход, не все amount).
        $transactionCreate = $spec['paths']['/transactions']['post'] ?? null;
        $body = (string) json_encode($transactionCreate);
        Assert::assertTrue(str_contains($body, 'MoneyMinor'), 'POST /transactions must reference MoneyMinor');
    }
}
