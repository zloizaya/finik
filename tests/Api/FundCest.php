<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class FundCest
{
    public function crudLifecycle(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/funds', [
            'name' => 'ФондТест Основной',
            'description' => 'Тестовый фонд',
            'targetAmount' => 1_000_000,
            'sortOrder' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);
        $I->seeResponseContainsJson(['data' => [
            'name' => 'ФондТест Основной',
            'targetAmount' => 1_000_000,
            'isActive' => true,
            'sortOrder' => 5,
            'balance' => 0,
            'progressPercent' => 0,
        ]]);

        $I->sendGET('/funds/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id]]);

        $I->sendPATCH('/funds/' . $id, ['name' => 'ФондТест Обновлённый', 'targetAmount' => 2_000_000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'name' => 'ФондТест Обновлённый',
            'targetAmount' => 2_000_000,
        ]]);

        $I->sendDELETE('/funds/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/funds/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'isActive' => false]]);
    }

    public function duplicateNameIsConflict(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/funds', ['name' => 'ФондТест Дубль']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);

        $I->sendPOST('/funds', ['name' => 'фондтест дубль']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/funds/' . $id);
    }

    public function allocateAndWithdraw(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Движение');

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => 100_000,
            'date' => '2031-01-10',
            'description' => 'Пополнение',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $firstAllocation = $this->id($I);

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => -40_000,
            'date' => '2031-01-11',
            'description' => 'Изъятие',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $secondAllocation = $this->id($I);

        $I->sendGET('/funds/' . $id . '/allocations');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            ['id' => $firstAllocation, 'amount' => 100_000],
            ['id' => $secondAllocation, 'amount' => -40_000],
        ]]);

        $I->sendGET('/funds/balances?asOf=2031-12-31&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['funds' => [[
            'id' => $id,
            'balance' => 60_000,
        ]]]]);

        $I->sendDELETE('/funds/' . $id . '/allocations/' . $firstAllocation);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/funds/' . $id . '/allocations/' . $secondAllocation);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/funds/' . $id);
    }

    public function zeroAmountIsUnprocessable(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Ноль');

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => 0,
            'date' => '2031-01-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/funds/' . $id);
    }

    public function overWithdrawalIsUnprocessable(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Изъятие');

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => 50_000,
            'date' => '2031-01-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $allocationId = $this->id($I);

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => -60_000,
            'date' => '2031-01-11',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/funds/' . $id . '/allocations/' . $allocationId);
        $I->sendDELETE('/funds/' . $id);
    }

    public function futureDateIsAllowed(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Будущее');

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => 10_000,
            'date' => '2035-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $allocationId = $this->id($I);

        $I->sendDELETE('/funds/' . $id . '/allocations/' . $allocationId);
        $I->sendDELETE('/funds/' . $id);
    }

    public function freeCashEqualsWalletsMinusFunds(ApiTester $I): void
    {
        $fundId = $this->createFund($I, 'ФондТест Свободные');

        $I->sendPOST('/funds/' . $fundId . '/allocations', [
            'amount' => 123_456,
            'date' => '2031-01-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $allocationId = $this->id($I);

        $I->sendGET('/funds/free-cash?asOf=2031-12-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $freeCash = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertIsArray($freeCash);
        $I->assertSame(
            (int) $freeCash['total'] - (int) $freeCash['allocated'],
            (int) $freeCash['free'],
        );
        $I->assertGreaterThanOrEqual(123_456, (int) $freeCash['allocated']);
        $I->assertSame(300, (int) $freeCash['safetyRatioPermille']);

        $I->sendDELETE('/funds/' . $fundId . '/allocations/' . $allocationId);
        $I->sendDELETE('/funds/' . $fundId);
    }

    public function isActiveFilter(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Фильтр');

        $I->sendGET('/funds?isActive=1&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);

        $I->sendDELETE('/funds/' . $id);

        $I->sendGET('/funds?isActive=1&perPage=200');
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id == ' . $id . ')]');

        $I->sendGET('/funds?isActive=0&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);
    }

    public function deleteAllocationIsIdempotentOnlyOnce(ApiTester $I): void
    {
        $id = $this->createFund($I, 'ФондТест Удаление');

        $I->sendPOST('/funds/' . $id . '/allocations', [
            'amount' => 10_000,
            'date' => '2031-02-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $allocationId = $this->id($I);

        $I->sendDELETE('/funds/' . $id . '/allocations/' . $allocationId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/funds/' . $id . '/allocations/' . $allocationId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/funds/' . $id);
    }

    public function validationErrors(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/funds', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/funds', ['name' => 'ФондТест Отрицательный', 'targetAmount' => -1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/funds', ['name' => 'ФондТест Кошелёк', 'walletId' => 999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function accountantCanReadButNotWrite(ApiTester $I): void
    {
        $this->login($I, 'accountant@finik.local', 'acc123');

        $I->sendGET('/funds');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/funds/balances');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/funds/free-cash');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/funds', ['name' => 'ФондТест Бухгалтер']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->login($I, 'admin@finik.local', 'secret123');
    }

    public function managerCanWrite(ApiTester $I): void
    {
        $this->login($I, 'manager@finik.local', 'mng123');

        $I->sendPOST('/funds', ['name' => 'ФондТест Менеджер']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);
        $I->sendDELETE('/funds/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->login($I, 'admin@finik.local', 'secret123');
    }

    private function createFund(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/funds', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return $this->id($I);
    }

    private function id(ApiTester $I): int
    {
        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function login(ApiTester $I, string $email, string $password): void
    {
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }
}
