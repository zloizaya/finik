<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\PayrollStage8Helper;
use Codeception\Util\HttpCode;

use function is_array;
use function json_decode;

final class NdflReportingCest
{
    use PayrollStage8Helper;

    public function _after(ApiTester $I): void
    {
        $this->stage8Clean();
    }

    public function sixNdflPreviewLegacyWarningExportRegistryAndDownload(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, [
            'fullName' => 'Налоговый Сотрудник',
            'salary' => 1000000,
            'birthDate' => '1990-05-15',
            'address' => 'Москва, ул. Тверская, 1',
        ]);
        $this->stage8InnDocument($I, $employeeId, '770123456789');
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2026);

        $paymentId = $this->stage8Payroll($I, $employeeId, '2026-02-01', '2026-02-28');
        $walletId = $this->stage8Wallet($I, 'Налоговый кошелёк');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/' . $paymentId . '/pay', ['walletId' => $walletId, 'date' => '2026-03-05']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-03-10',
            'endDate' => '2026-03-19',
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacationId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/payroll/tax-reports/6-ndfl?year=2026&quarter=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'year' => 2026,
            'quarter' => 1,
            'periodStart' => '2026-01-01',
            'periodEnd' => '2026-03-31',
            'totals' => [
                'incomeKopecks' => 2149425,
                'deductionKopecks' => 0,
                'taxableBaseKopecks' => 2149425,
                'taxAssessedKopecks' => 279425,
                'taxWithheldKopecks' => 149425,
            ],
            'section1' => [[
                'rateBps' => 1300,
                'rateLabel' => '13%',
                'line020' => 2149425,
                'line030' => 0,
                'line040' => 279425,
                'line070' => 149425,
            ]],
            'section2' => [[
                'incomeCode' => '2000',
                'dateOfReceipt' => '2026-02-28',
                'dateOfWithholding' => '2026-03-05',
                'paymentDate' => '2026-03-05',
                'amountKopecks' => 1149425,
                'taxWithheldKopecks' => 149425,
                'count' => 1,
            ]],
        ]]);
        $report = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        $warnings = is_array($report['warnings'] ?? null) ? $report['warnings'] : [];
        $I->assertNotEmpty($warnings);

        $I->sendPOST('/payroll/tax-reports/6-ndfl/exports', ['year' => 2026, 'quarter' => 1]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => [
            'reportType' => '6-ndfl',
            'year' => 2026,
            'quarter' => 1,
            'fileName' => '6-ndfl_2026_Q1.xml',
            'mimeType' => 'application/xml',
        ]]);
        $exportId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $attachmentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.attachmentId')[0] ?? 0);
        $I->assertGreaterThan(0, $exportId);
        $I->assertGreaterThan(0, $attachmentId);

        $I->sendGET('/payroll/tax-reports/exports');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $exportId]]]]);
        $I->sendGET('/payroll/tax-reports/exports/' . $exportId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/tax-reports/exports/' . $exportId . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/xml');
        $xml = (string) $I->grabResponse();
        $I->assertStringStartsWith('<?xml', $xml);
        $I->assertStringContainsString('<Расчет6НДФЛ', $xml);
        $I->assertStringContainsString('Год="2026"', $xml);
        $I->assertStringContainsString('Квартал="1"', $xml);
        $I->assertStringContainsString('СуммаДохода="1149425"', $xml);

        $I->sendGET('/attachments/' . $attachmentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertStringContainsString('Расчет6НДФЛ', (string) $I->grabResponse());

        $I->sendGET('/payroll/tax-reports/6-ndfl?year=bad&quarter=1');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/tax-reports/6-ndfl?year=2026&quarter=5');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/tax-reports/6-ndfl/exports', ['quarter' => 1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/tax-reports/exports/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendGET('/payroll/tax-reports/exports/999999999/download');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function twoNdflListRequiredDataChecksExportXmlAndRbac(ApiTester $I): void
    {
        $completeEmployee = $this->stage8Employee($I, [
            'fullName' => 'Полный Налоговый',
            'salary' => 1000000,
            'birthDate' => '1985-01-20',
            'address' => 'Санкт-Петербург, Невский пр., 10',
        ]);
        $this->stage8InnDocument($I, $completeEmployee, '780123456789');
        $incompleteEmployee = $this->stage8Employee($I, [
            'fullName' => 'Неполный Налоговый',
            'salary' => 500000,
        ]);
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2026);
        $this->stage8Payroll($I, $completeEmployee, '2026-01-01', '2026-01-31');
        $this->stage8Payroll($I, $incompleteEmployee, '2026-01-01', '2026-01-31');

        $I->sendGET('/payroll/tax-reports/2-ndfl?year=2026');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'year' => 2026,
            'items' => [[
                'employeeId' => $completeEmployee,
                'inn' => '780123456789',
                'birthDate' => '1985-01-20',
                'status' => 'active',
                'ready' => true,
                'missingFields' => [],
                'incomeCodes' => [[
                    'incomeCode' => '2000',
                    'amountKopecks' => 1149425,
                    'taxAssessedKopecks' => 149425,
                ]],
            ], [
                'employeeId' => $incompleteEmployee,
                'ready' => false,
                'missingFields' => ['inn', 'birthDate', 'address'],
            ]],
        ]]);

        $I->sendGET('/payroll/tax-reports/2-ndfl?year=2026&employeeId=' . $completeEmployee);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['employeeId' => $completeEmployee]]]]);
        $I->sendGET('/payroll/tax-reports/2-ndfl?year=2026&employeeId=999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendGET('/payroll/tax-reports/2-ndfl?year=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Критично неполные данные → 422 с описанием.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/tax-reports/2-ndfl/exports', ['year' => 2026]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'ndfl_employee_data_incomplete']]);
        $response = json_decode((string) $I->grabResponse(), true);
        $employees = $response['error_data']['employees'] ?? [];
        $I->assertIsArray($employees);
        $foundIncomplete = null;
        foreach ($employees as $employeeMissing) {
            if (is_array($employeeMissing) && ($employeeMissing['employeeId'] ?? null) === $incompleteEmployee) {
                $foundIncomplete = $employeeMissing;
                break;
            }
        }
        $I->assertIsArray($foundIncomplete);
        $I->assertSame(['inn', 'birthDate', 'address'], $foundIncomplete['missingFields'] ?? null);

        $I->sendPOST('/payroll/tax-reports/2-ndfl/exports', [
            'year' => 2026,
            'employeeId' => $completeEmployee,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => [
            'reportType' => '2-ndfl',
            'year' => 2026,
            'employeeId' => $completeEmployee,
            'fileName' => '2-ndfl_2026_employee_' . $completeEmployee . '.xml',
        ]]);
        $exportId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendGET('/payroll/tax-reports/exports/' . $exportId . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/xml');
        $xml = (string) $I->grabResponse();
        $I->assertStringContainsString('<Справки2НДФЛ', $xml);
        $I->assertStringContainsString('ФИО="Полный Налоговый"', $xml);
        $I->assertStringContainsString('ИНН="780123456789"', $xml);
        $I->assertStringContainsString('Код="2000"', $xml);
        $I->assertStringContainsString('Сумма="1149425"', $xml);

        $I->sendPOST('/payroll/tax-reports/2-ndfl/exports', ['year' => 2026, 'employeeId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendPOST('/payroll/tax-reports/2-ndfl/exports', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // RBAC.
        $this->stage8LoginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/tax-reports/6-ndfl?year=2026&quarter=1');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/tax-reports/2-ndfl?year=2026');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/tax-reports/6-ndfl/exports', ['year' => 2026, 'quarter' => 1]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $this->stage8LoginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/tax-reports/6-ndfl?year=2026&quarter=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/tax-reports/2-ndfl?year=2026');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/tax-reports/exports');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function stage8InnDocument(ApiTester $I, int $employeeId, string $inn): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/employee-document-kinds');
        $I->seeResponseCodeIs(HttpCode::OK);
        $kinds = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        $kindId = null;
        foreach ($kinds as $kind) {
            if (is_array($kind) && ($kind['code'] ?? null) === 'inn') {
                $kindId = (int) $kind['id'];
                break;
            }
        }
        $I->assertNotNull($kindId);
        $I->sendPOST('/employees/' . $employeeId . '/documents', [
            'kindId' => $kindId,
            'number' => $inn,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
    }
}
