<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class EmployeeEducationCest
{
    public function managesEducation(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I);

        $I->sendPOST("/employees/{$employeeId}/education", [
            'level' => 'higher',
            'institution' => 'МГУ',
            'faculty' => 'Экономический',
            'specialty' => 'Финансы',
            'graduationYear' => 2020,
            'documentNumber' => 'ДИПЛОМ-1',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $itemId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/employees/{$employeeId}/education/{$itemId}", ['graduationYear' => 2021]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/employees/{$employeeId}/education");
        $I->seeResponseContainsJson(['data' => [['id' => $itemId, 'graduationYear' => 2021]]]);

        $I->sendPOST("/employees/{$employeeId}/education", ['level' => 'bad', 'institution' => 'X', 'graduationYear' => 2020]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST("/employees/{$employeeId}/education", ['level' => 'higher', 'institution' => 'X', 'graduationYear' => 2999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET("/employees/{$employeeId}/education");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST("/employees/{$employeeId}/education", ['level' => 'higher', 'institution' => 'X', 'graduationYear' => 2020]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}/education/{$itemId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I): int
    {
        $I->sendPOST('/employees', ['fullName' => 'Образование ' . bin2hex(random_bytes(3)), 'position' => 'Специалист', 'hireDate' => '2026-01-01', 'salary' => 100000]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
