<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\PayrollStage8Helper;
use Codeception\Util\HttpCode;

final class EmployeeBenefitsCest
{
    use PayrollStage8Helper;

    public function _after(ApiTester $I): void
    {
        $this->stage8Clean();
    }

    public function maternityInformationalAndEmployerPaidWorkflows(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Пособие Сотрудник', 'salary' => 36500000]);
        foreach (['2024-01-01', '2025-01-01', '2026-01-01'] as $date) {
            $this->stage8Policy($I, $date);
        }
        $this->stage8Calendar($I, 2024);
        $this->stage8Calendar($I, 2025);
        $this->stage8Payroll($I, $employeeId, '2024-01-01', '2024-01-31');
        $this->stage8Payroll($I, $employeeId, '2025-01-01', '2025-01-31');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/benefits/calculate', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'startDate' => '2026-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'mode' => 'informational',
            'isInformational' => true,
            'affectsPayroll' => false,
            'days' => 140,
            'grossAmount' => 16092020,
            'informationalAmount' => 16092020,
            'employerAmount' => 0,
            'ndfl' => 0,
            'contributions' => 0,
            'netAmount' => 0,
            'deductionAmount' => 0,
            'payableAmount' => 0,
        ]]);
        $I->seeResponseContainsJson(['data' => ['accruals' => [
            ['monthStart' => '2026-03-01', 'grossAmount' => 3563233, 'isInformational' => true],
            ['monthStart' => '2026-04-01', 'grossAmount' => 3448290],
            ['monthStart' => '2026-05-01', 'grossAmount' => 3563233],
            ['monthStart' => '2026-06-01', 'grossAmount' => 3448290],
            ['monthStart' => '2026-07-01', 'grossAmount' => 2068974],
        ]]]);

        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'startDate' => '2026-03-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $informationalId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'draft',
            'isInformational' => true,
            'grossAmount' => 16092020,
            'accruals' => [['monthStart' => '2026-03-01'], ['monthStart' => '2026-07-01']],
        ]]);

        $I->sendGET('/payroll/benefits?employeeId=' . $employeeId . '&kind=maternity&status=draft&mode=informational');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'id' => $informationalId,
            'mode' => 'informational',
            'kindLabel' => 'Пособие по беременности и родам',
        ]]]]);

        $I->sendGET('/payroll/benefits/' . $informationalId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll/benefits/' . $informationalId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);
        $I->sendPOST('/payroll/benefits/' . $informationalId . '/pay', ['walletId' => 1]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'benefit_informational_mode']]);
        $I->sendPATCH('/payroll/benefits/' . $informationalId, ['endDate' => '2026-04-01']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/benefits/' . $informationalId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);
        $I->sendPOST('/payroll/benefits/' . $informationalId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Работодатель платит: НДФЛ/взносы и выплата через кошелёк.
        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'mode' => 'employer_paid',
            'startDate' => '2026-03-01',
            'maternityCase' => 'normal',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $employerBenefitId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'mode' => 'employer_paid',
            'isInformational' => false,
            'grossAmount' => 16092020,
            'employerAmount' => 16092020,
            'ndfl' => 2091963,
            'contributions' => 4827606,
            'netAmount' => 14000057,
            'payableAmount' => 14000057,
        ]]);

        $I->sendPOST('/payroll/benefits/' . $employerBenefitId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $walletId = $this->stage8Wallet($I, 'Пособийный кошелёк');
        $I->sendPOST('/payroll/benefits/' . $employerBenefitId . '/pay', [
            'walletId' => $walletId,
            'date' => '2026-04-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'paidAt' => '2026-04-01',
            'walletId' => $walletId,
            'payableAmount' => 14000057,
        ]]);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);
        $I->sendGET('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'type' => 'expense',
            'amount' => 14000057,
            'walletId' => $walletId,
            'date' => '2026-04-01',
        ]);
        $I->sendPOST('/payroll/benefits/' . $employerBenefitId . '/pay', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST('/payroll/benefits/' . $employerBenefitId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function childcareScheduleManualCorrectionsValidationAndRbac(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Пособие Ребёнок', 'salary' => 36500000]);
        $this->stage8Policy($I, '2026-01-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/benefits/calculate', [
            'employeeId' => $employeeId,
            'kind' => 'childcare',
            'startDate' => '2026-01-01',
            'childOrder' => 1,
            'manualEarningsYear1Kopecks' => 36500000,
            'manualEarningsYear2Kopecks' => 36500000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'kind' => 'childcare',
            'grossAmount' => 21888000,
            'informationalAmount' => 21888000,
            'accruals' => [['monthStart' => '2026-01-01', 'grossAmount' => 1216000]],
        ]]);
        $accrualCount = $I->grabDataFromResponseByJsonPath('$.data.accruals');
        $I->assertCount(18, $accrualCount[0]);

        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'childcare',
            'mode' => 'informational',
            'startDate' => '2026-01-01',
            'childOrder' => 1,
            'manualEarningsYear1Kopecks' => 36500000,
            'manualEarningsYear2Kopecks' => 36500000,
            'manualAmountKopecks' => 1000000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $benefitId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1000000,
            'accruals' => [['grossAmount' => 55556], ['grossAmount' => 55556]],
        ]]);

        $I->sendPATCH('/payroll/benefits/' . $benefitId, ['manualAmountKopecks' => 2000000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 2000000]]);
        $I->sendPATCH('/payroll/benefits/' . $benefitId, ['manualAmountKopecks' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 21888000]]);

        $I->sendDELETE('/payroll/benefits/' . $benefitId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/benefits/' . $benefitId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'bad',
            'startDate' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'mode' => 'bad',
            'startDate' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/benefits', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'startDate' => '2001-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/benefits', [
            'employeeId' => 999999999,
            'kind' => 'maternity',
            'startDate' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendGET('/payroll/benefits?kind=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/benefits/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->stage8LoginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/benefits');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $this->stage8LoginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/benefits');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/benefits/calculate', [
            'employeeId' => $employeeId,
            'kind' => 'maternity',
            'startDate' => '2026-04-01',
            'manualEarningsYear1Kopecks' => 36500000,
            'manualEarningsYear2Kopecks' => 36500000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
