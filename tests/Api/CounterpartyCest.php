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
use App\Tests\Support\Helper\SberStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;
use function str_contains;

/**
 * Тесты справочника контрагентов (создание, синхронизация, просмотр).
 *
 * @group sber
 */
final readonly class CounterpartyCest
{
    private function configureCorrespondents(ApiTester $I, array $correspondents): void
    {
        (new SberStub())->configure(['correspondents' => $correspondents]);
    }

    private function sync(ApiTester $I): void
    {
        $I->sendPOST('/counterparties/sync');
    }

    public function _after(ApiTester $I): void
    {
        (new SberStub())->clear();
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

public function syncImportsNewCorrespondents(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $name1 = 'ООО Ромашка-' . $suffix;
        $name2 = 'ИП Иванов-' . $suffix;
        $name3 = 'ПАО Газпром-' . $suffix;
        $this->configureCorrespondents($I, [
            ['externalId' => 'ext-1-' . $suffix, 'name' => $name1, 'inn' => '77' . substr(bin2hex(random_bytes(4)), 0, 8), 'accountNumber' => '40702810100000000001'],
            ['externalId' => 'ext-2-' . $suffix, 'name' => $name2, 'inn' => '77' . substr(bin2hex(random_bytes(4)), 0, 9)],
            ['externalId' => 'ext-3-' . $suffix, 'name' => $name3, 'inn' => null],
        ]);

        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['status' => 'success', 'created' => 3, 'updated' => 0, 'failed' => 0],
        ]);

        $I->sendGET('/counterparties');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['name' => $name1]]]);
        $I->seeResponseContainsJson(['data' => [['name' => $name3, 'inn' => null]]]);

        $names = array_column($this->responseData($I), 'name');
        $matched = array_values(array_filter($names, static fn (string $name): bool => str_contains($name, $suffix)));
        $I->assertCount(3, $matched);
    }

    public function syncUpdatesExistingCorrespondents(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $this->configureCorrespondents($I, [
            ['externalId' => 'upd-1-' . $suffix, 'name' => 'ООО Старое имя', 'inn' => '7707654321'],
            ['externalId' => 'upd-2-' . $suffix, 'name' => 'ИП Иванов', 'inn' => '775123456789'],
        ]);

        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 2, 'updated' => 0]]);

        $this->configureCorrespondents($I, [
            ['externalId' => 'upd-1-' . $suffix, 'name' => 'ООО Новое имя', 'inn' => '7707654321'],
            ['externalId' => 'upd-2-' . $suffix, 'name' => 'ИП Иванов И.И.', 'inn' => '775123456789'],
        ]);

        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'updated' => 2, 'failed' => 0]]);

        $I->sendGET('/counterparties?search=Новое имя');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['name' => 'ООО Новое имя']]]);
    }

    public function syncIsIdempotent(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $this->configureCorrespondents($I, [
            ['externalId' => 'i-1-' . $suffix, 'name' => 'ООО Ромашка', 'inn' => '7701234567'],
        ]);

        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1, 'updated' => 0]]);

        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'updated' => 0, 'failed' => 0]]);
    }

    public function listSupportsSearchByInn(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $this->configureCorrespondents($I, [
            ['externalId' => 's-1-' . $suffix, 'name' => 'ООО Альфа', 'inn' => '7701111111'],
            ['externalId' => 's-2-' . $suffix, 'name' => 'ООО Бета', 'inn' => '7702222222'],
        ]);
        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties?search=7701111111');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['name' => 'ООО Альфа']]]);
        $I->assertCount(1, $this->responseData($I));
    }

    public function viewReturnsCorrespondent(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . substr(bin2hex(random_bytes(4)), 0, 8);
        $this->configureCorrespondents($I, [
            ['externalId' => 'v-1-' . $suffix, 'name' => 'ООО Ромашка', 'inn' => $inn, 'kpp' => '770101001'],
        ]);
        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $id);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $id, 'name' => 'ООО Ромашка', 'inn' => $inn, 'kpp' => '770101001'],
        ]);

        $I->sendGET('/counterparties/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createCounterparty(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . substr(bin2hex(random_bytes(4)), 0, 8);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО НоваяКомпания-' . $suffix,
            'inn' => $inn,
            'kpp' => '770101001',
            'accountNumber' => '40702810100000000099',
            'bankName' => 'ПАО Банк',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['status' => 'success']);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $id);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'name' => 'ООО НоваяКомпания-' . $suffix,
                'inn' => $inn,
                'kpp' => '770101001',
                'accountNumber' => '40702810100000000099',
                'bankName' => 'ПАО Банк',
            ],
        ]);
    }

    public function createCounterpartyRequiresName(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['inn' => '7701234567']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createCounterpartyInvalidFieldsFail(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Длинный ИНН',
            'inn' => str_repeat('7', 33),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createCounterpartyAppearsInSearch(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . substr(bin2hex(random_bytes(4)), 0, 8);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Поиск-' . $suffix,
            'inn' => $inn,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['name' => 'ООО Поиск-' . $suffix]]]);
        $I->assertCount(1, $this->responseData($I));
    }

    public function syncRequiresAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function syncRequiresAdminRole(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');

        $I->amBearerAuthenticated($token);
        $this->sync($I);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function listRequiresAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/counterparties');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    /**
     * @return array<int, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }
}