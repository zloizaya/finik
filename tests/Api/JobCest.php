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
use DateTimeImmutable;

use function bin2hex;
use function dirname;
use function exec;
use function implode;
use function random_bytes;
use function substr;

/**
 * Тесты модуля очереди задач: список, просмотр, фильтры и запуск воркера.
 *
 * Задача создаётся асинхронной синхронизацией выписки
 * (`POST /bank/statements/sync` с `async: true`); выполнить её можно
 * консольной командой `queue:run <id>`.
 *
 * @group bank
 */
final readonly class JobCest
{
    private const DATE = '2026-09-01';

    public function enqueueCreatesPendingJob(ApiTester $I): void
    {
        ['connectionId' => $connectionId, 'walletId' => $walletId] = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => $connectionId,
            'from' => self::DATE,
            'to' => self::DATE,
            'async' => true,
        ]);

        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'type' => 'bank:statement:sync',
                'status' => 'pending',
                'attempts' => 0,
                'payload' => [
                    'connectionId' => $connectionId,
                    'from' => self::DATE,
                    'to' => self::DATE,
                ],
            ],
        ]);

        $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/jobs/{$jobId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $jobId, 'type' => 'bank:statement:sync']]);

        $this->cleanup($I, $connectionId, $walletId);
    }

    public function enqueueUnknownConnectionReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => 99999999,
            'from' => self::DATE,
            'to' => self::DATE,
            'async' => true,
        ]);

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function enqueueValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => 1,
            'from' => self::DATE,
            'async' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => 1,
            'from' => '01.09.2026',
            'to' => self::DATE,
            'async' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listFiltersByTypeAndStatus(ApiTester $I): void
    {
        ['connectionId' => $connectionId, 'walletId' => $walletId] = $this->createConnection($I);
        $jobId = $this->enqueue($I, $connectionId);

        $I->sendGET('/jobs?type=bank:statement:sync');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $I->sendGET('/jobs?status=pending');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $I->sendGET('/jobs?status=pending,running');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $I->sendGET('/jobs?status=failed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $I->sendGET('/jobs?type=recurring:run');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $this->cleanup($I, $connectionId, $walletId);
    }

    public function listValidationFails(ApiTester $I): void
    {
        $I->sendGET('/jobs?type=unknown:type');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/jobs?status=unknown-status');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/jobs?perPage=500');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listIsPaginated(ApiTester $I): void
    {
        ['connectionId' => $connectionId, 'walletId' => $walletId] = $this->createConnection($I);
        $jobId = $this->enqueue($I, $connectionId);

        $I->sendGET('/jobs?page=1&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['page' => 1, 'perPage' => 1]]);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $I->sendGET('/jobs?page=2&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['page' => 2]]);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['id' => $jobId]]]]);

        $this->cleanup($I, $connectionId, $walletId);
    }

    public function viewUnknownJobReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/jobs/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function queueRunProcessesJob(ApiTester $I): void
    {
        ['connectionId' => $connectionId, 'walletId' => $walletId] = $this->createConnection($I);
        $jobId = $this->enqueue($I, $connectionId);

        $output = $this->runConsole('queue:run ' . $jobId);
        $I->assertStringContainsString('status=done', $output);

        $I->sendGET("/jobs/{$jobId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $jobId,
                'status' => 'done',
                'attempts' => 1,
            ],
        ]);

        // Повторный запуск завершённой задачи её не меняет.
        $output = $this->runConsole('queue:run ' . $jobId);
        $I->assertStringContainsString('status=done', $output);

        $I->sendGET("/jobs/{$jobId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'done', 'attempts' => 1]]);

        $this->cleanup($I, $connectionId, $walletId);
    }

    public function queueRunUnknownJobFails(ApiTester $I): void
    {
        $output = $this->runConsole('queue:run 99999999');
        $I->assertStringContainsString('not found.', $output);
    }

    public function jobsRequireAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('not-a-token');

        $I->sendGET('/jobs');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->sendGET('/jobs/1');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function jobsForbiddenForManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/jobs');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated('not-a-token');
    }

    private function enqueue(ApiTester $I, int $connectionId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => $connectionId,
            'from' => self::DATE,
            'to' => self::DATE,
            'async' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @return array{connectionId: int, walletId: int}
     */
    private function createConnection(ApiTester $I): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Job wallet', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $walletId,
            'externalAccountNumber' => substr(bin2hex(random_bytes(10)), 0, 20),
            'displayName' => 'Очередь задач',
            'isActive' => true,
            'credentials' => [
                'client_id' => 'stub-client-id',
                'client_secret' => 'stub-client-secret',
                'refresh_token' => 'stub-refresh-token',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $connectionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        return ['connectionId' => $connectionId, 'walletId' => $walletId];
    }

    private function cleanup(ApiTester $I, int $connectionId, int $walletId): void
    {
        $I->sendDELETE("/bank/connections/{$connectionId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * Прогон консольной команды приложения (тесты выполняются в контейнере).
     */
    private function runConsole(string $command): string
    {
        $binary = dirname(__DIR__, 2) . '/yii';
        /** @var list<string> $output */
        $output = [];
        exec('php ' . escapeshellarg($binary) . ' ' . $command . ' 2>&1', $output);

        return implode("\n", $output);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
        $I->amBearerAuthenticated($token);

        return $token;
    }
}
