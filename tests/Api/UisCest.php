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
use App\Tests\Support\Helper\UisClientStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;
use function random_int;
use function strrpos;
use function substr;

/**
 * UIS: настройки, webhook, журнал звонков и исходящий звонок.
 */
final class UisCest
{
    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        $this->counterpartyIds = [];
        UisClientStub::clear();
    }

    public function settingsAreAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $userId = (string) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? '');

        $I->sendPATCH('/uis/settings', [
            'isEnabled' => true,
            'apiEndpoint' => 'https://uis.example.test',
            'accessToken' => 'test-token',
            'employeeMap' => [$userId => '1001'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'enabled' => true,
                'apiEndpoint' => 'https://uis.example.test',
                'tokenConfigured' => true,
                'employeeMap' => [$userId => '1001'],
            ],
        ]);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/uis/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/uis/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function testConnectionUsesStubWithoutCalling(ApiTester $I): void
    {
        UisClientStub::configure([
            'employees' => [
                ['id' => 1, 'extension' => '1001', 'name' => 'Тестовый сотрудник'],
            ],
            'fail' => true,
        ]);
        $this->enableIntegration($I, '1001');

        $I->sendPOST('/uis/settings/test');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'ok' => true,
                'employees' => [
                    ['id' => 1, 'extension' => '1001', 'name' => 'Тестовый сотрудник'],
                ],
            ],
        ]);
    }

    public function webhookStoresCallAndMatchesCounterparty(ApiTester $I): void
    {
        $secret = $this->enableIntegration($I, '1001');
        $phone = '7999' . random_int(1000000, 9999999);
        $externalCallId = 'uis-call-' . bin2hex(random_bytes(4));

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPOST('/counterparties', [
            'name' => 'UIS counterparty ' . bin2hex(random_bytes(3)),
            'phone' => $phone,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/uis/webhook/definitely-wrong-secret', [
            'call_session_id' => $externalCallId,
            'event' => 'call.completed',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->sendPOST('/uis/webhook/' . $secret, [
            'call_session_id' => $externalCallId,
            'event' => 'call.completed',
            'direction' => 'in',
            'status' => 'completed',
            'from_number' => $phone,
            'to_number' => '1001',
            'started_at' => '2026-12-15T10:00:00+00:00',
            'ended_at' => '2026-12-15T10:02:30+00:00',
            'duration_seconds' => 150,
            'recording_url' => 'https://records.example.test/' . $externalCallId . '.mp3',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['ok' => true]]);

        $I->sendGET('/uis/call-logs', ['counterpartyId' => $counterpartyId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [[
                    'externalCallId' => $externalCallId,
                    'direction' => 'in',
                    'status' => 'completed',
                    'fromNumber' => $phone,
                    'toNumber' => '1001',
                    'durationSeconds' => 150,
                    'recordingUrl' => 'https://records.example.test/' . $externalCallId . '.mp3',
                    'counterpartyId' => $counterpartyId,
                ]],
            ],
        ]);
    }

    public function callbackStartsCallFromEmployeeExtension(ApiTester $I): void
    {
        $externalCallId = 'callback-' . bin2hex(random_bytes(4));
        UisClientStub::configure([
            'startCall' => ['call_session_id' => $externalCallId],
        ]);
        $this->enableIntegration($I, '1001');

        $phone = '+7999' . random_int(1000000, 9999999);
        $I->haveHttpHeader('Idempotency-Key', 'uis-callback-' . bin2hex(random_bytes(6)));
        $I->sendPOST('/uis/callback', [
            'toNumber' => $phone,
            'counterpartyId' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'externalCallId' => $externalCallId,
                'direction' => 'out',
                'status' => 'ringing',
                'fromNumber' => '1001',
            ],
        ]);

        $I->sendGET('/uis/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'extension' => '1001',
                'employee' => 'sip/1001',
                'configured' => true,
            ],
        ]);

        $I->sendGET('/uis/call-logs', ['direction' => 'out', 'status' => 'ringing']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [[
                    'externalCallId' => $externalCallId,
                    'direction' => 'out',
                ]],
            ],
        ]);
    }

    private function enableIntegration(ApiTester $I, string $extension): string
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/auth/me');
        $userId = (string) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? '');

        $I->sendPATCH('/uis/settings', [
            'isEnabled' => true,
            'apiEndpoint' => 'https://uis.example.test',
            'accessToken' => 'test-token',
            'employeeMap' => [$userId => $extension],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/uis/settings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $path = (string) ($I->grabDataFromResponseByJsonPath('$.data.webhookPath')[0] ?? '');

        return substr($path, (int) strrpos($path, '/') + 1);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
