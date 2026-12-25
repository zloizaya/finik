<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class EmploymentContractCest
{
    public function adminManagesContractsAmendmentsAndTermination(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $employeeId = $this->makeEmployee($I, $admin);

        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-001',
            'type' => 'main',
            'startDate' => '2026-01-01',
            'position' => 'Менеджер',
            'salaryKopecks' => 10000000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['employeeId' => $employeeId, 'number' => 'ТД-001', 'type' => 'main', 'status' => 'active']]);
        $contractId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-002',
            'type' => 'main',
            'startDate' => '2026-02-01',
            'position' => 'Менеджер',
            'salaryKopecks' => 11000000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-003',
            'type' => 'main',
            'startDate' => '2026-03-01',
            'position' => 'Менеджер',
            'salaryKopecks' => 12000000,
            'status' => 'draft',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $draftId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendPOST("/employees/{$employeeId}/contracts/{$draftId}/activate");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendDELETE("/employees/{$employeeId}/contracts/{$draftId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH("/employees/{$employeeId}/contracts/{$contractId}", ['position' => 'Ведущий менеджер']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['position' => 'Ведущий менеджер']]);

        $I->sendPOST("/employees/{$employeeId}/contracts/{$contractId}/amendments", [
            'number' => 'ДС-1',
            'date' => '2026-04-01',
            'changes' => ['salaryKopecks' => 13000000],
            'reason' => 'Пересмотр оклада',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $amendmentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendGET("/employees/{$employeeId}/contracts/{$contractId}/amendments");
        $I->seeResponseContainsJson(['data' => [['id' => $amendmentId, 'number' => 'ДС-1']]]);
        $I->sendPATCH("/employees/{$employeeId}/contracts/{$contractId}/amendments/{$amendmentId}", ['reason' => 'Уточнение']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}/contracts/{$contractId}/amendments/{$amendmentId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/hr-orders', [
            'type' => 'termination',
            'number' => 'ПР-УВ-1',
            'date' => '2026-05-01',
            'employeeId' => $employeeId,
            'payload' => ['reason' => 'Соглашение сторон'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $orderId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/employees/{$employeeId}/contracts/{$contractId}/terminate", [
            'terminationDate' => '2026-05-31',
            'terminationReason' => 'Соглашение сторон',
            'orderId' => 999999999,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/employees/{$employeeId}/contracts/{$contractId}/terminate", [
            'terminationDate' => '2026-05-31',
            'terminationReason' => 'Соглашение сторон',
            'orderId' => $orderId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'terminated', 'terminationDate' => '2026-05-31']]);

        $I->sendGET("/employees/{$employeeId}/history");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            ['eventType' => 'contract_created'],
            ['eventType' => 'contract_amended'],
            ['eventType' => 'contract_terminated'],
            ['eventType' => 'order_created'],
        ]]);

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function validationAndRbac(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $employeeId = $this->makeEmployee($I, $admin);

        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => '',
            'type' => 'bad',
            'startDate' => 'not-date',
            'position' => '',
            'salaryKopecks' => -1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-1',
            'type' => 'main',
            'startDate' => '2026-05-10',
            'endDate' => '2026-05-01',
            'position' => 'Специалист',
            'salaryKopecks' => 100000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-2',
            'type' => 'main',
            'startDate' => '2026-01-01',
            'position' => 'Специалист',
            'salaryKopecks' => 100000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET("/employees/{$employeeId}/contracts");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/employees/{$employeeId}/history");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST("/employees/{$employeeId}/contracts", ['number' => 'ЗАПРЕТ']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $manager = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($manager);
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => 'ТД-М',
            'type' => 'part_time',
            'startDate' => '2026-01-01',
            'position' => 'Совместитель',
            'salaryKopecks' => 50000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I, string $token): int
    {
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Договор Тест ' . bin2hex(random_bytes(3)),
            'position' => 'Специалист',
            'hireDate' => '2026-01-01',
            'salary' => 10000000,
            'currency' => 'RUB',
        ]);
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
