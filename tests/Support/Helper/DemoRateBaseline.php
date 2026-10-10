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

namespace App\Tests\Support\Helper;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Базовый набор демокурсов как после `db:seed` (SeedCommand).
 *
 * Cest'ы валют (`CurrencyCest`, `MultiCurrencyCest`) чистят таблицу курсов
 * целиком (`currency:rates:clear`), и без восстановления базовые демоданные
 * (валютная транзакция сидов) теряют курс: отчёты других цестов (например,
 * LegalEntity-консолидация) получают warnings `currency_rate_unavailable`
 * и падают вперемешку с порядком тестов. Вызывать сразу после чистки.
 *
 * Значения и даты — копия SeedCommand: USD→RUB 95,00 на дату валютного
 * поступления сидов (10-е число месяца за 5 месяцев до текущего) и на
 * сегодня, EUR→RUB 104,50 на сегодня. POST /currency/rates — upsert по
 * паре+дате, повторный вызов безопасен.
 */
final class DemoRateBaseline
{
    public static function restore(ApiTester $I): void
    {
        // Тесты аутентификации оставляют после себя чужой/невалидный токен,
        // а восстановление требует админ-доступа — логинимся заново
        // (демо-учётка user:seed, как в Helper\Auth).
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', [
            'email' => 'admin@finik.local',
            'password' => 'secret123',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabDataFromResponseByJsonPath('$.data.token')[0];
        $I->amBearerAuthenticated((string) $token);

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $historyMonth = $today->modify('first day of this month')->modify('-5 months');
        $historyDate = $historyMonth
            ->setDate(
                (int) $historyMonth->format('Y'),
                (int) $historyMonth->format('n'),
                10,
            )
            ->format('Y-m-d');

        $rates = [
            ['USD', 9500, $historyDate],
            ['USD', 9500, $today->format('Y-m-d')],
            ['EUR', 10450, $today->format('Y-m-d')],
        ];

        foreach ($rates as [$currency, $rate, $rateDate]) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/currency/rates', [
                'currency' => $currency,
                'baseCurrency' => 'RUB',
                'rate' => $rate,
                'rateDate' => $rateDate,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
        }
    }
}
