<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\PayrollStage8Helper;
use Codeception\Util\HttpCode;

use function json_decode;

final class VacationPayCest
{
    use PayrollStage8Helper;

    public function _after(ApiTester $I): void
    {
        $this->stage8Clean();
    }

    public function workflowCalculationCreateOverlapApprovePayAndCancel(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['salary' => 1000000]);
        $this->stage8Policy($I, '2025-01-01');
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2025);
        $this->stage8Calendar($I, 2026);
        $this->stage8Payroll($I, $employeeId, '2025-01-01', '2025-01-31');

        $orderId = $this->stage8HrOrder($I, $employeeId, 'vacation', '2026-01-01', [
            'startDate' => '2026-01-10',
            'endDate' => '2026-01-19',
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2026-01-10',
            'endDate' => '2026-01-19',
            'hrOrderId' => $orderId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'hrOrderId' => $orderId,
            'days' => 10,
            'averageEarningsKopecks' => 1000000,
            'averageDailyKopecks' => 34130,
            'grossAmount' => 341300,
            'vacationPayKopecks' => 341300,
            'ndfl' => 44369,
            'contributions' => 102390,
            'netAmount' => 296931,
            'deductionAmount' => 0,
            'payableAmount' => 296931,
            'warnings' => [],
        ]]);
        $I->seeResponseContainsJson(['data' => ['breakdown' => ['days' => 10, 'average' => [
            'monthsCount' => 12,
            'denominatorTenths' => 293,
            'earningsKopecks' => 1000000,
        ]]]]);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-01-10',
            'endDate' => '2026-01-19',
            'hrOrderId' => $orderId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacationId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $vacationId);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'draft',
            'statusLabel' => 'Черновик',
            'grossAmount' => 341300,
            'netAmount' => 296931,
        ]]);

        // Пересечение с неотменённым отпуском — 409.
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-01-15',
            'endDate' => '2026-01-25',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'vacation_overlap']]);

        // PATCH черновика пересчитывает 5 дней.
        $I->sendPATCH('/payroll/vacations/' . $vacationId, ['endDate' => '2026-01-14']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'endDate' => '2026-01-14',
            'days' => 5,
            'grossAmount' => 170650,
            'ndfl' => 22185,
            'contributions' => 51195,
            'netAmount' => 148465,
        ]]);

        $I->sendGET('/payroll/vacations?employeeId=' . $employeeId . '&status=draft&from=2026-01-01&to=2026-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'id' => $vacationId,
            'employeeId' => $employeeId,
            'status' => 'draft',
            'hrOrderId' => $orderId,
        ]]]]);

        $I->sendGET('/payroll/vacations/' . $vacationId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved', 'statusLabel' => 'Утверждён']]);

        $I->sendPATCH('/payroll/vacations/' . $vacationId, ['endDate' => '2026-01-15']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendDELETE('/payroll/vacations/' . $vacationId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $walletId = $this->stage8Wallet($I, 'Отпускной кошелёк');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAt' => '2026-01-15',
            'walletId' => $walletId,
            'payableAmount' => 148465,
        ]]);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);

        $I->sendGET('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'type' => 'expense',
            'amount' => 148465,
            'walletId' => $walletId,
            'date' => '2026-01-15',
        ]);

        $I->sendPOST('/payroll/vacations/' . $vacationId . '/pay', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Второй черновик: отмена и удаление.
        $draftId = $this->createVacation($I, $employeeId, '2026-02-01', '2026-02-05');
        $I->sendPOST('/payroll/vacations/' . $draftId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled', 'statusLabel' => 'Отменён']]);
        $I->sendPOST('/payroll/vacations/' . $draftId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/vacations/' . $draftId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $deletableId = $this->createVacation($I, $employeeId, '2026-03-01', '2026-03-03');
        $I->sendDELETE('/payroll/vacations/' . $deletableId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/vacations/' . $deletableId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function validationManualOverridesAndRbac(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Отпускной Проверка']);
        $this->stage8Policy($I, '2026-01-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-10',
            'endDate' => '2026-04-19',
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'averageDailyKopecks' => 100000,
            'grossAmount' => 1000000,
            'ndfl' => 130000,
            'contributions' => 300000,
            'netAmount' => 870000,
            'warnings' => ['manual_average_daily_used'],
        ]]);

        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-10',
            'endDate' => '2026-04-19',
            'manualEarningsKopecks' => 12000000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'averageEarningsKopecks' => 12000000,
            'averageDailyKopecks' => 34130,
            'warnings' => ['manual_average_earnings_used'],
        ]]);

        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2001-04-10',
            'endDate' => '2001-04-19',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'payroll_policy_missing']]);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-19',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => 999999999,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $badOrderId = $this->stage8HrOrder($I, $employeeId, 'promotion', '2026-04-01');
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
            'hrOrderId' => $badOrderId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
            'days' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/payroll/vacations?status=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/vacations/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // RBAC: manager 403, accountant 200/201.
        $this->stage8LoginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/vacations');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->stage8LoginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/vacations');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/vacations/calculate', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-21',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
    }

    public function approvedVacationReducesSalaryWorkingDaysWithoutDoubleCountingAbsence(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Отпускной Календарь', 'salary' => 2800000]);
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2026);

        // Связанное отсутствие не должно вычитаться дважды.
        $I->sendGET('/absence-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $types = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        $typeId = null;
        foreach ($types as $type) {
            if (is_array($type) && ($type['code'] ?? null) === 'vacation') {
                $typeId = (int) $type['id'];
                break;
            }
        }
        $I->assertNotNull($typeId);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/absences', [
            'employeeId' => $employeeId,
            'typeId' => $typeId,
            'startDate' => '2026-02-05',
            'endDate' => '2026-02-14',
            'comment' => 'Отпуск',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $absenceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-02-05',
            'endDate' => '2026-02-14',
            'absenceId' => $absenceId,
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacationId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-02-01',
            'periodEnd' => '2026-02-28',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        // Все 28 дней календаря рабочие: 10 дней отпуска, 18 отработано.
        // 2 800 000 × 18 / 28 = 1 800 000; + отпускные в ФОТ не входят.
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1800000,
            'ndfl' => 234000,
            'contributions' => 540000,
            'netAmount' => 1566000,
            'breakdown' => [
                'days' => [
                    'totalWorkingDaysInMonth' => 28,
                    'absentWorkingDays' => 10,
                    'workedWorkingDays' => 18,
                ],
                'absences' => [[
                    'typeCode' => 'vacation',
                    'startDate' => '2026-02-05',
                    'endDate' => '2026-02-14',
                    'workingDays' => 10,
                ]],
            ],
        ]]);
    }

    private function createVacation(ApiTester $I, int $employeeId, string $start, string $end): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => $start,
            'endDate' => $end,
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }
}
