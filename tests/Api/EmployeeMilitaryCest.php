<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class EmployeeMilitaryCest
{
    public function upsertsMilitaryRegistration(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I);

        $I->sendGET("/employees/{$employeeId}/military");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPUT("/employees/{$employeeId}/military", [
            'rank' => 'Рядовой',
            'category' => 'А-1',
            'vus' => 'ВУС-1',
            'registrationType' => 'general',
            'commissionDate' => '2020-06-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['rank' => 'Рядовой', 'registrationType' => 'general']]);

        $I->sendPUT("/employees/{$employeeId}/military", ['rank' => 'Сержант', 'registrationType' => 'special']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/employees/{$employeeId}/military");
        $I->seeResponseContainsJson(['data' => ['rank' => 'Сержант', 'registrationType' => 'special']]);

        $I->sendPUT("/employees/{$employeeId}/military", ['registrationType' => 'bad']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET("/employees/{$employeeId}/military");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPUT("/employees/{$employeeId}/military", ['rank' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $manager = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($manager);
        $I->sendPUT("/employees/{$employeeId}/military", ['rank' => 'Лейтенант']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}/military");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I): int
    {
        $I->sendPOST('/employees', ['fullName' => 'Воинский ' . bin2hex(random_bytes(3)), 'position' => 'Специалист', 'hireDate' => '2026-01-01', 'salary' => 100000]);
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
