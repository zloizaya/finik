<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class EmployeeHistoryCest
{
    public function autoRecordsPositionSalaryAndStatusChanges(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'История Тест ' . bin2hex(random_bytes(3)),
            'position' => 'Стажёр',
            'hireDate' => '2026-01-01',
            'salary' => 5000000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $employeeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/employees/{$employeeId}", [
            'position' => 'Специалист',
            'salary' => 8000000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/employees/{$employeeId}/terminate", ['terminationDate' => '2026-12-31']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/employees/{$employeeId}/history");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            ['eventType' => 'position_change', 'fromValue' => ['position' => 'Стажёр'], 'toValue' => ['position' => 'Специалист']],
            ['eventType' => 'salary_change', 'fromValue' => ['salary' => 5000000], 'toValue' => ['salary' => 8000000]],
            ['eventType' => 'status_change', 'toValue' => ['status' => 'terminated', 'terminationDate' => '2026-12-31']],
        ]]);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET("/employees/{$employeeId}/history");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
