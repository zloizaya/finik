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

use function bin2hex;
use function dirname;
use function exec;
use function is_array;
use function random_bytes;
use function str_repeat;
use function substr;

/**
 * Тесты справочника контрагентов (CRUD).
 */
final readonly class CounterpartyCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function createCounterparty(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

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

    public function createCounterpartyRejectsInvalidRequisites(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Плохой ИНН',
            'inn' => '12345',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/counterparties', [
            'name' => 'ООО Плохой КПП',
            'inn' => '7701234567',
            'kpp' => '123',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/counterparties', [
            'name' => 'ООО Плохой ОГРН',
            'inn' => '7701234567',
            'ogrn' => '123',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createCounterpartyAppearsInSearch(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Поиск-' . $suffix,
            'inn' => $inn,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => 'ООО Поиск-' . $suffix]]]]);
        $I->assertCount(1, $this->responseData($I));
    }

    public function viewReturnsCounterparty(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Ромашка-' . $suffix,
            'inn' => $inn,
            'kpp' => '770101001',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $id, 'name' => 'ООО Ромашка-' . $suffix, 'inn' => $inn, 'kpp' => '770101001'],
        ]);

        $I->sendGET('/counterparties/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createCounterpartyWithFlagsAndTerms(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Флаг-' . $suffix,
            'inn' => $inn,
            'isCustomer' => true,
            'isSupplier' => false,
            'creditLimit' => 1000000,
            'paymentTermDays' => 30,
            'notes' => 'Работаем с отсрочкой',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'isCustomer' => true,
                'isSupplier' => false,
                'creditLimit' => 1000000,
                'paymentTermDays' => 30,
                'notes' => 'Работаем с отсрочкой',
            ],
        ]);
    }

    public function updateCounterpartyChangesFlagsAndFields(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО До-' . $suffix,
            'inn' => $inn,
            'isCustomer' => false,
            'paymentTermDays' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPATCH("/counterparties/{$id}", [
            'name' => 'ООО После-' . $suffix,
            'isCustomer' => true,
            'isSupplier' => true,
            'creditLimit' => 2500000,
            'paymentTermDays' => 45,
            'notes' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/counterparties/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'name' => 'ООО После-' . $suffix,
                'isCustomer' => true,
                'isSupplier' => true,
                'creditLimit' => 2500000,
                'paymentTermDays' => 45,
                'notes' => null,
            ],
        ]);

        $I->sendPATCH("/counterparties/{$id}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listFiltersByRole(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'Покупатель-' . $suffix,
            'isCustomer' => true,
            'isSupplier' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/counterparties', [
            'name' => 'Поставщик-' . $suffix,
            'isCustomer' => false,
            'isSupplier' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/counterparties?role=customer&search=' . $suffix);
        $I->seeResponseCodeIs(HttpCode::OK);
        $customers = $this->responseData($I);
        $I->assertCount(1, $customers);
        $I->assertSame('Покупатель-' . $suffix, $customers[0]['name']);

        $I->sendGET('/counterparties?role=supplier&search=' . $suffix);
        $I->seeResponseCodeIs(HttpCode::OK);
        $suppliers = $this->responseData($I);
        $I->assertCount(1, $suppliers);
        $I->assertSame('Поставщик-' . $suffix, $suppliers[0]['name']);

        $I->sendGET('/counterparties?role=investor');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listReturnsCounterpartiesWithoutSearch(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => 'ООО Список-' . $suffix,
            'inn' => '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/counterparties');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => 'ООО Список-' . $suffix]]]]);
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
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }
}