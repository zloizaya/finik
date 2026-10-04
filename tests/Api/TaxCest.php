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
 * Tax: профиль налогового режима, расчёт налога за период и календарь.
 */
final readonly class TaxCest
{
    public function createProfileSuccess(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income_expense', 'rate' => 15, 'region' => '77']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'regime' => 'usn_income_expense',
                'rate' => 15,
                'region' => '77',
                'isActive' => true,
            ],
        ]);
    }

    public function createdProfileIsReadable(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income', 'rate' => 6]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/tax/profile');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['regime' => 'usn_income', 'rate' => 6],
        ]);
    }

    public function createProfileReplacesPrevious(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'osno', 'rate' => 20]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Профиль singleton: повторное создание заменяет предыдущий, а не падает в 409.
        $I->sendPOST('/tax/profile', ['regime' => 'patent', 'rate' => 6]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['regime' => 'patent', 'rate' => 6]]);
    }

    public function createProfileWithoutRegimeFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['rate' => 15]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createProfileWithUnknownRegimeFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'autonomous']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createProfileWithOutOfRangeRateFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income', 'rate' => 250]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function calculationReturnsResult(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income_expense', 'rate' => 15]);

        $I->sendGET('/tax/calculation?from=2026-01-01&to=2026-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
    }

    public function calculationRejectsInvertedPeriod(ApiTester $I): void
    {
        $I->sendGET('/tax/calculation?from=2026-03-31&to=2026-03-01');

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function calendarReturnsYear(ApiTester $I): void
    {
        $I->sendGET('/tax/calendar?year=2026');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['year' => 2026],
        ]);
    }

    public function calendarDefaultsToCurrentYear(ApiTester $I): void
    {
        $I->sendGET('/tax/calendar');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['year' => (int) date('Y')],
        ]);
    }
}