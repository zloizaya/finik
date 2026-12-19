<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;

final readonly class EmployeeDocumentCest
{
    public function adminManagesKindsAndDocuments(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $employeeId = $this->makeEmployee($I);
        $code = 'test_kind_' . bin2hex(random_bytes(3));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employee-document-kinds', [
            'code' => $code,
            'name' => 'Тестовый документ',
            'requiresExpiry' => true,
            'sort' => 100,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $kindId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => ['code' => $code, 'requiresExpiry' => true]]);

        $I->sendPATCH('/employee-document-kinds/' . $kindId, ['name' => 'Тестовый документ 2']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Тестовый документ 2']]);

        $I->sendPOST("/employees/{$employeeId}/documents", [
            'kindId' => $kindId,
            'number' => '001',
            'issuedAt' => '2026-01-01',
            'expiresAt' => '2027-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $docId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'kindId' => $kindId,
            'number' => '001',
            'status' => 'active',
        ]]);

        $I->sendPOST("/employees/{$employeeId}/documents", [
            'kindId' => $kindId,
            'number' => '001',
            'expiresAt' => '2027-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/employees/{$employeeId}/documents", [
            'kindId' => $kindId,
            'number' => '002',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/employees/{$employeeId}/documents", [
            'kindId' => $kindId,
            'number' => '003',
            'expiresAt' => '2020-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET("/employees/{$employeeId}/documents");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $docId, 'kindName' => 'Тестовый документ 2']]]);

        $I->sendGET('/employees/documents/expiring?days=30');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH("/employees/{$employeeId}/documents/{$docId}", ['status' => 'archived']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'archived']]);

        $I->sendGET("/employees/{$employeeId}/documents?activeOnly=1");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame([], $I->grabDataFromResponseByJsonPath('$.data')[0]);

        $I->sendDELETE("/employees/{$employeeId}/documents/{$docId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function accountantReadOnlyAndManagerCanManage(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $employeeId = $this->makeEmployee($I);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/employee-document-kinds');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/employees/{$employeeId}/documents");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employee-document-kinds', ['code' => 'denied_kind', 'name' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST("/employees/{$employeeId}/documents", ['kindId' => 1, 'number' => '1']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET("/employees/{$employeeId}/documents");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/employee-document-kinds');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/employee-document-kinds', ['code' => 'denied_kind', 'name' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Документный Сотрудник ' . bin2hex(random_bytes(2)),
            'position' => 'Специалист',
            'hireDate' => '2025-01-01',
            'salary' => 1000000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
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
