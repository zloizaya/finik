<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\PayrollStage8Helper;
use Codeception\Util\HttpCode;

final class SeveranceCest
{
    use PayrollStage8Helper;

    public function _after(ApiTester $I): void
    {
        $this->stage8Clean();
    }

    public function terminationOrderPreviewApprovePayAndConflicts(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Увольняемый Сотрудник', 'salary' => 1000000]);
        $this->stage8Policy($I, '2025-01-01');
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2025);
        $this->stage8Calendar($I, 2026);
        $this->stage8Payroll($I, $employeeId, '2025-01-01', '2025-01-31');

        $orderId = $this->stage8HrOrder($I, $employeeId, 'termination', '2026-01-10', [
            'terminationDate' => '2026-01-15',
            'reason' => 'Соглашение сторон',
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/severance/calculate', [
            'employeeId' => $employeeId,
            'terminationHrOrderId' => $orderId,
            'unusedVacationDays' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'terminationHrOrderId' => $orderId,
            'terminationDate' => '2026-01-15',
            'severanceDays' => 30,
            'severanceMultiplierBps' => 10000,
            'unusedVacationDays' => 5,
            'unusedVacationDaysSource' => 'manual',
            'averageEarningsKopecks' => 1000000,
            'averageDailyKopecks' => 2740,
            'severanceAmountKopecks' => 82200,
            'vacationCompensationKopecks' => 13700,
            'exemptAmountKopecks' => 82200,
            'taxableAmountKopecks' => 13700,
            'grossAmount' => 95900,
            'ndfl' => 1781,
            'contributions' => 4110,
            'netAmount' => 94119,
            'deductionAmount' => 0,
            'payableAmount' => 94119,
        ]]);
        $I->seeResponseContainsJson(['data' => ['breakdown' => [
            'average' => ['workingDaysInWindow' => 365, 'averageDailyKopecks' => 2740],
            'severanceBaseAmountKopecks' => 82200,
        ]]]);

        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'terminationHrOrderId' => $orderId,
            'unusedVacationDays' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $severanceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $severanceId);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'draft',
            'statusLabel' => 'Черновик',
            'grossAmount' => 95900,
            'netAmount' => 94119,
        ]]);

        $I->sendGET('/payroll/severance?employeeId=' . $employeeId . '&status=draft&from=2026-01-01&to=2026-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'id' => $severanceId,
            'employeeId' => $employeeId,
            'terminationHrOrderId' => $orderId,
            'terminationDate' => '2026-01-15',
        ]]]]);

        $I->sendGET('/payroll/severance/' . $severanceId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll/severance/' . $severanceId . '/pay', ['walletId' => 1]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/severance/' . $severanceId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved', 'statusLabel' => 'Утверждён']]);
        $I->sendPATCH('/payroll/severance/' . $severanceId, ['unusedVacationDays' => 6]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendDELETE('/payroll/severance/' . $severanceId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/severance/' . $severanceId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $walletId = $this->stage8Wallet($I, 'Расчётный кошелёк');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/severance/' . $severanceId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAt' => '2026-01-15',
            'walletId' => $walletId,
            'payableAmount' => 94119,
        ]]);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);
        $I->sendGET('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'type' => 'expense',
            'amount' => 94119,
            'walletId' => $walletId,
            'date' => '2026-01-15',
        ]);
        $I->sendPOST('/payroll/severance/' . $severanceId . '/pay', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/severance/' . $severanceId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function autoUnusedVacationDaysValidationCancelDeleteAndRbac(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Увольняемый Авто', 'salary' => 1000000]);
        $this->stage8Policy($I, '2025-01-01');
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2025);
        $this->stage8Calendar($I, 2026);
        $this->stage8Payroll($I, $employeeId, '2025-01-01', '2025-01-31');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-01-01',
            'endDate' => '2026-01-10',
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacationId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll/severance/calculate', [
            'employeeId' => $employeeId,
            'terminationDate' => '2026-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        // 28 дней в год − 10 использованных = 18.
        $I->seeResponseContainsJson(['data' => [
            'unusedVacationDays' => 18,
            'unusedVacationDaysSource' => 'derived',
        ]]);

        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'terminationDate' => '2026-01-15',
            'severanceDays' => 10,
            'severanceMultiplierBps' => 5000,
            'unusedVacationDays' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $severanceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'severanceDays' => 10,
            'severanceMultiplierBps' => 5000,
            'unusedVacationDays' => 0,
            'grossAmount' => 13700,
        ]]);
        $I->sendPOST('/payroll/severance/' . $severanceId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled', 'statusLabel' => 'Отменён']]);
        $I->sendPOST('/payroll/severance/' . $severanceId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $draftId = $this->createSeverance($I, $employeeId, '2026-02-15');
        $I->sendDELETE('/payroll/severance/' . $draftId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/severance/' . $draftId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Валидация ссылок и периода.
        $vacationOrderId = $this->stage8HrOrder($I, $employeeId, 'vacation', '2026-03-01');
        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'terminationHrOrderId' => $vacationOrderId,
            'terminationDate' => '2026-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'contractId' => 999999999,
            'terminationDate' => '2026-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/severance', [
            'employeeId' => 999999999,
            'terminationDate' => '2026-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'terminationDate' => '2001-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/severance?status=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/severance/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->stage8LoginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/severance');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $this->stage8LoginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/severance');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/severance/calculate', [
            'employeeId' => $employeeId,
            'terminationDate' => '2026-01-15',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createSeverance(ApiTester $I, int $employeeId, string $date): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/severance', [
            'employeeId' => $employeeId,
            'terminationDate' => $date,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }
}
