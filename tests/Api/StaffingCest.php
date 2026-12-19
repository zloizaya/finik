<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function json_decode;
use function random_bytes;

final readonly class StaffingCest
{
    public function adminManagesStaffingAndCoverage(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I, $admin);
        $code = 'SP-' . bin2hex(random_bytes(3));

        $I->sendPOST('/staff-positions', [
            'name' => 'Инженер',
            'code' => $code,
            'salaryMinKopecks' => 10000000,
            'salaryMaxKopecks' => 15000000,
            'rate' => '1.00',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['name' => 'Инженер', 'code' => $code, 'status' => 'active']]);
        $positionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/staff-positions', ['name' => 'Дубль', 'code' => $code]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/staff-positions', ['name' => '', 'code' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/staff-positions/{$positionId}", ['rate' => '2.50', 'salaryMinKopecks' => 12000000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['rate' => '2.50']]);

        $I->sendPOST('/staff-units', [
            'positionId' => $positionId,
            'employeeId' => $employeeId,
            'rate' => '1.00',
            'startDate' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['positionId' => $positionId, 'employeeId' => $employeeId, 'isActive' => true]]);
        $unitId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/staff-units', [
            'positionId' => $positionId,
            'employeeId' => $employeeId,
            'rate' => '1.00',
            'startDate' => '2026-02-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/staff-units', [
            'positionId' => $positionId,
            'rate' => '0.50',
            'startDate' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacantId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/staff-units?positionId={$positionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $unitId], ['id' => $vacantId]]]);

        $I->sendGET("/staffing/coverage");
        $I->seeResponseCodeIs(HttpCode::OK);
        $coverage = json_decode((string) $I->grabResponse(), true);
        $row = null;
        foreach ($coverage['data']['positions'] ?? [] as $item) {
            if (($item['code'] ?? null) === $code) {
                $row = $item;
            }
        }
        $I->assertNotNull($row);
        $I->assertSame(2, $row['units']);
        $I->assertSame(1, $row['occupied']);
        $I->assertSame(1, $row['vacant']);
        $I->assertSame('1.00', $row['occupiedRate']);
        $I->assertSame('0.50', $row['vacantRate']);

        $I->sendDELETE("/staff-positions/{$positionId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['usageCount' => 2]]);

        $I->sendPOST("/staff-units/{$unitId}/release", ['endDate' => '2026-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['endDate' => '2026-06-30', 'isActive' => false]]);

        $I->sendPOST('/staff-units', [
            'positionId' => $positionId,
            'employeeId' => $employeeId,
            'startDate' => '2026-07-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $newUnitId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/staff-units/{$newUnitId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/staff-units/{$vacantId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/staff-units/{$unitId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH("/staff-positions/{$positionId}", ['status' => 'archived']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/staff-positions?activeOnly=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/staff-positions/{$positionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/staff-positions/{$positionId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function rbacForStaffing(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I, $admin);
        $code = 'RB-' . bin2hex(random_bytes(3));
        $I->sendPOST('/staff-positions', ['name' => 'Аналитик', 'code' => $code]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $positionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET('/staff-positions');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/staff-units');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/staffing/coverage');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/staff-positions', ['name' => 'Нельзя', 'code' => 'NO-' . $code]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/staff-units', ['positionId' => $positionId, 'startDate' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $manager = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($manager);
        $I->sendPOST('/staff-positions', ['name' => 'Менеджерская', 'code' => 'MG-' . $code]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $managerPositionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendPOST('/staff-units', ['positionId' => $managerPositionId, 'employeeId' => $employeeId, 'startDate' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $unitId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendPOST("/staff-units/{$unitId}/release", []);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/staff-units/{$unitId}");
        $I->sendDELETE("/staff-positions/{$managerPositionId}");
        $I->sendDELETE("/staff-positions/{$positionId}");
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I, string $token): int
    {
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Штат Тест ' . bin2hex(random_bytes(3)),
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
