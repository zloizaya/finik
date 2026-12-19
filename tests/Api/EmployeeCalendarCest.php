<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_column;
use function array_filter;
use function array_values;
use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

final class EmployeeCalendarCest
{
    public function calendarReturnsAllEventTypesAndValidatesFilters(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $suffix = bin2hex(random_bytes(3));
        $employeeName = 'Календарь Сотрудник ' . $suffix;

        $I->sendPOST('/employees', [
            'fullName' => $employeeName,
            'position' => 'Специалист',
            'hireDate' => '2020-05-15',
            'salary' => 10000000,
            'currency' => 'RUB',
            'birthDate' => '1985-05-20',
            'probationEndDate' => '2036-02-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $employeeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $kindCode = 'calendar_kind_' . $suffix;
        $I->sendPOST('/employee-document-kinds', [
            'code' => $kindCode,
            'name' => 'Документ календаря ' . $suffix,
            'requiresExpiry' => true,
            'sort' => 100,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $kindId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/employees/{$employeeId}/documents", [
            'kindId' => $kindId,
            'number' => 'DOC-' . $suffix,
            'expiresAt' => '2036-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $contractNumber = 'ТД-' . $suffix;
        $I->sendPOST("/employees/{$employeeId}/contracts", [
            'number' => $contractNumber,
            'type' => 'main',
            'startDate' => '2025-01-01',
            'endDate' => '2036-03-01',
            'position' => 'Специалист',
            'salaryKopecks' => 10000000,
            'status' => 'active',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST("/employees/{$employeeId}/certifications", [
            'name' => 'Сертификация ' . $suffix,
            'issuer' => 'Учебный центр',
            'issuedAt' => '2024-01-01',
            'expiresAt' => '2036-04-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST("/employees/{$employeeId}/consents", [
            'type' => 'personal_data',
            'signedAt' => '2024-01-01',
            'expiresAt' => '2036-05-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $absenceTypeId = $this->absenceTypeIdByCode($I, 'vacation');
        $I->sendPOST('/absences', [
            'employeeId' => $employeeId,
            'typeId' => $absenceTypeId,
            'startDate' => '2036-06-01',
            'endDate' => '2036-06-10',
            'comment' => 'Календарный отпуск',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/employees/calendar?from=2036-01-01&to=2036-12-31&types=birthday,work_anniversary,probation_end,contract_end,document_expiring,certification_expiring,consent_expiring,absence');
        $I->seeResponseCodeIs(HttpCode::OK);
        $events = $this->events($I);
        $mine = array_values(array_filter(
            $events,
            static fn (array $event): bool => (int) ($event['employeeId'] ?? 0) === $employeeId,
        ));

        $I->assertSame(
            [
                'document_expiring',
                'probation_end',
                'contract_end',
                'certification_expiring',
                'consent_expiring',
                'work_anniversary',
                'birthday',
                'absence',
            ],
            array_column($mine, 'type'),
        );
        $I->assertSame(
            [
                '2036-01-15',
                '2036-02-01',
                '2036-03-01',
                '2036-04-01',
                '2036-05-01',
                '2036-05-15',
                '2036-05-20',
                '2036-06-01',
            ],
            array_column($mine, 'date'),
        );

        $byType = [];
        foreach ($mine as $event) {
            $byType[$event['type']] = $event;
            $I->assertSame($employeeName, $event['employeeName']);
            $I->assertArrayHasKey('meta', $event);
        }
        $I->assertSame('День рождения: ' . $employeeName, $byType['birthday']['title']);
        $I->assertSame(51, $byType['birthday']['meta']['age']);
        $I->assertStringContainsString('в компании', (string) $byType['work_anniversary']['title']);
        $I->assertSame($contractNumber, $byType['contract_end']['meta']['contractNumber']);
        $I->assertStringContainsString($contractNumber, (string) $byType['contract_end']['title']);
        $I->assertSame($absenceId, $byType['absence']['meta']['absenceId']);
        $I->assertSame('2036-06-01', $byType['absence']['meta']['startDate']);
        $I->assertSame('2036-06-10', $byType['absence']['meta']['endDate']);

        $I->sendGET("/employees/calendar?from=2036-01-01&to=2036-12-31&types=birthday,absence");
        $I->seeResponseCodeIs(HttpCode::OK);
        $filtered = array_values(array_filter(
            $this->events($I),
            static fn (array $event): bool => (int) ($event['employeeId'] ?? 0) === $employeeId,
        ));
        $I->assertSame(['birthday', 'absence'], array_column($filtered, 'type'));

        $I->sendGET('/employees/calendar?from=2036-12-31&to=2036-01-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/employees/calendar?from=2036-01-01&to=2036-12-31&types=birthday,unknown');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/employees/calendar?from=2036-01-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/employees/calendar?from=bad&to=2036-12-31');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE("/absences/{$absenceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function calendarRbacAllowsAdminManagerAndAccountant(ApiTester $I): void
    {
        foreach (
            [
                ['admin@finik.local', 'secret123'],
                ['manager@finik.local', 'mng123'],
                ['accountant@finik.local', 'acc123'],
            ] as [$email, $password]
        ) {
            $this->loginAs($I, $email, $password);
            $I->sendGET('/employees/calendar?from=2036-01-01&to=2036-01-02');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['status' => 'success']);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(ApiTester $I): array
    {
        $decoded = json_decode((string) $I->grabResponse(), true);
        Assert::assertIsArray($decoded);
        $events = $decoded['data']['events'] ?? null;
        Assert::assertIsArray($events);

        /** @var list<array<string, mixed>> $events */
        $events = $events;

        return $events;
    }

    private function absenceTypeIdByCode(ApiTester $I, string $code): int
    {
        $I->sendGET('/absence-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode((string) $I->grabResponse(), true);
        $types = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        foreach ($types as $type) {
            if (is_array($type) && ($type['code'] ?? null) === $code) {
                return (int) $type['id'];
            }
        }

        Assert::fail('Absence type not found: ' . $code);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? ''));
    }
}
