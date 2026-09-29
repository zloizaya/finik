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

final readonly class HealthCest
{
    /**
     * GET /health — публичный liveness: процесс жив, БД отвечает.
     */
    public function healthReturnsOk(ApiTester $I): void
    {
        $I->sendGET('/health');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson(
            [
                'status' => 'success',
                'data' => [
                    'status' => 'ok',
                    'db' => 'ok',
                ],
            ],
        );
        $I->seeResponseContains('"timestamp"');
    }

    /**
     * GET /ready — БД доступна, применены все миграции (applied == total, latest задан).
     */
    public function readyReturnsOkWhenMigrationsApplied(ApiTester $I): void
    {
        $I->sendGET('/ready');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson(
            [
                'status' => 'success',
                'data' => [
                    'status' => 'ok',
                    'db' => 'ok',
                ],
            ],
        );

        $payload = json_decode($I->grabResponse(), true, 512, JSON_THROW_ON_ERROR);
        $migrations = $payload['data']['migrations'];

        $I->assertGreaterThan(0, $migrations['total']);
        $I->assertSame($migrations['total'], $migrations['applied']);
        $I->assertNotEmpty($migrations['latest']);
    }

    /**
     * Healthcheck не требует авторизации даже при невалидном Bearer-токене.
     */
    public function healthChecksArePublic(ApiTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer invalid-token');
        $I->sendGET('/health');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'ok']]);

        $I->sendGET('/ready');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'ok']]);
    }
}
