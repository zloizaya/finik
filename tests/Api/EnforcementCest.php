<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\PayrollStage8Helper;
use Codeception\Util\HttpCode;

use function json_decode;

final class EnforcementCest
{
    use PayrollStage8Helper;

    public function _after(ApiTester $I): void
    {
        $this->stage8Clean();
    }

    public function documentsWithholdingsCapsArrearsTransferRegisterAndPayablePayout(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Алиментный Сотрудник', 'salary' => 1000000]);
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2026);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'recipient' => 'Получатель алиментов',
            'basisDocument' => 'Исполнительный лист №1',
            'percentBps' => 2500,
            'periodStart' => '2026-01-01',
            'priority' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $doc1 = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'kindLabel' => 'Алименты',
            'percentBps' => 2500,
            'fixedAmountKopecks' => null,
            'priority' => 1,
            'status' => 'active',
            'statusLabel' => 'Действует',
        ]]);

        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'writ',
            'recipient' => 'Банк-взыскатель',
            'basisDocument' => 'Исполнительный лист №2',
            'percentBps' => 5000,
            'periodStart' => '2026-01-01',
            'priority' => 2,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $doc2 = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/payroll/enforcement-documents?employeeId=' . $employeeId . '&status=active&kind=alimony');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $doc1]]]]);
        $I->sendGET('/payroll/enforcement-documents/' . $doc1);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH('/payroll/enforcement-documents/' . $doc2, ['recipient' => 'Банк-взыскатель 2']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['recipient' => 'Банк-взыскатель 2']]);

        // Зарплата за февраль: net 1 000 000, кап 50% = 500 000.
        $febPaymentId = $this->stage8Payroll($I, $employeeId, '2026-02-01', '2026-02-28');
        $I->sendGET('/payroll/' . $febPaymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1149425,
            'ndfl' => 149425,
            'netAmount' => 1000000,
            'deductionAmount' => 500000,
            'payableAmount' => 500000,
        ]]);

        // Отчёт по ФОТ: Начислено (net) до удержаний, К выплате (payable) — после удержаний.
        $I->sendGET('/reports/payroll?from=2026-02-01&to=2026-02-28');
        $I->seeResponseCodeIs(HttpCode::OK);
        $report = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertSame(1149425, $report['gross'] ?? null);
        $I->assertSame(149425, $report['ndfl'] ?? null);
        $I->assertSame(344828, $report['contributions'] ?? null);
        $I->assertSame(1000000, $report['net'] ?? null);
        $I->assertSame(500000, $report['deduction'] ?? null);
        $I->assertSame(500000, $report['payable'] ?? null);
        $I->assertSame(1494253, $report['total'] ?? null);
        $employeeRow = null;
        foreach ($report['byEmployee'] ?? [] as $row) {
            if (($row['employeeId'] ?? null) === $employeeId) {
                $employeeRow = $row;
                break;
            }
        }
        $I->assertNotNull($employeeRow);
        $I->assertSame(1000000, $employeeRow['net'] ?? null);
        $I->assertSame(500000, $employeeRow['deduction'] ?? null);
        $I->assertSame(500000, $employeeRow['payable'] ?? null);
        $I->assertSame(1494253, $employeeRow['total'] ?? null);

        $I->sendGET('/payroll/enforcement/withholdings?employeeId=' . $employeeId . '&documentId=' . $doc1);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'documentId' => $doc1,
            'employeeId' => $employeeId,
            'sourceType' => 'payroll',
            'sourceId' => $febPaymentId,
            'baseAmountKopecks' => 1000000,
            'claimedAmountKopecks' => 250000,
            'withheldAmountKopecks' => 250000,
            'arrearsBeforeKopecks' => 0,
            'arrearsAfterKopecks' => 0,
            'status' => 'withheld',
        ]]]]);
        $I->sendGET('/payroll/enforcement/withholdings?employeeId=' . $employeeId . '&documentId=' . $doc2);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'documentId' => $doc2,
            'baseAmountKopecks' => 1000000,
            'claimedAmountKopecks' => 500000,
            'withheldAmountKopecks' => 250000,
            'arrearsAfterKopecks' => 250000,
            'status' => 'withheld',
        ]]]]);

        // Выплата списывает payableAmount, а не netAmount.
        $walletId = $this->stage8Wallet($I, 'Алиментный кошелёк');
        $I->sendPOST('/payroll/' . $febPaymentId . '/pay', ['walletId' => $walletId, 'date' => '2026-02-28']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid', 'payableAmount' => 500000]]);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->sendGET('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['type' => 'expense', 'amount' => 500000, 'walletId' => $walletId]);
        $I->sendGET('/payroll/enforcement/withholdings?employeeId=' . $employeeId . '&status=transferred');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        // Март: долг 250 000 по второму документу → кап 70% = 700 000.
        $marPaymentId = $this->stage8Payroll($I, $employeeId, '2026-03-01', '2026-03-31');
        $I->sendGET('/payroll/' . $marPaymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'netAmount' => 1000000,
            'deductionAmount' => 700000,
            'payableAmount' => 300000,
        ]]);
        $I->sendGET('/payroll/enforcement/withholdings?employeeId=' . $employeeId . '&documentId=' . $doc2 . '&status=withheld');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'sourceId' => $marPaymentId,
            'claimedAmountKopecks' => 750000,
            'withheldAmountKopecks' => 450000,
            'arrearsBeforeKopecks' => 250000,
            'arrearsAfterKopecks' => 300000,
            'status' => 'withheld',
        ]]]]);
        $withholdings = json_decode((string) $I->grabResponse(), true)['data']['items'] ?? [];
        $marchWithholdingId = (int) ($withholdings[0]['id'] ?? 0);
        $I->sendPOST('/payroll/enforcement/withholdings/' . $marchWithholdingId . '/transfer');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'transferred',
            'transferredAmountKopecks' => 450000,
        ]]);
        $I->sendPOST('/payroll/enforcement/withholdings/' . $marchWithholdingId . '/mark-transferred');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Реестр CSV/JSON.
        $I->sendGET('/payroll/enforcement/register?from=2026-02-01&to=2026-03-31&format=json');
        $I->seeResponseCodeIs(HttpCode::OK);
        $register = json_decode((string) $I->grabResponse(), true);
        $I->assertIsArray($register);
        $I->assertCount(4, $register['items']);
        $I->assertSame(1200000, $register['totals']['withheldAmount']);
        $I->sendGET('/payroll/enforcement/register?from=2026-02-01&to=2026-03-31&format=csv');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertStringContainsString('id,documentId,employeeId,employeeName', (string) $I->grabResponse());
        $I->sendGET('/payroll/enforcement/register?from=2026-03-31&to=2026-02-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/enforcement/register?from=bad&to=2026-03-31');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function attachesToVacationValidationCrudCancelAndRbac(ApiTester $I): void
    {
        $employeeId = $this->stage8Employee($I, ['fullName' => 'Отпускной Должник', 'salary' => 1000000]);
        $this->stage8Policy($I, '2026-01-01');
        $this->stage8Calendar($I, 2026);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'recipient' => 'Получатель',
            'basisDocument' => 'Лист',
            'percentBps' => 2500,
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $documentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/payroll/vacations', [
            'employeeId' => $employeeId,
            'startDate' => '2026-05-01',
            'endDate' => '2026-05-10',
            'manualAverageDailyKopecks' => 100000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $vacationId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1000000,
            'netAmount' => 870000,
            'deductionAmount' => 217500,
            'payableAmount' => 652500,
        ]]);
        $I->sendGET('/payroll/enforcement/withholdings?sourceType=vacation&employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [[
            'sourceType' => 'vacation',
            'sourceId' => $vacationId,
            'withheldAmountKopecks' => 217500,
        ]]]]);

        $I->sendPOST('/payroll/vacations/' . $vacationId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/vacations/' . $vacationId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/enforcement/withholdings?sourceType=vacation&employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['status' => 'cancelled']]]]);

        // Валидация документов.
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'recipient' => 'X',
            'basisDocument' => 'Y',
            'percentBps' => 2500,
            'fixedAmountKopecks' => 100000,
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'recipient' => 'X',
            'basisDocument' => 'Y',
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'bad',
            'recipient' => 'X',
            'basisDocument' => 'Y',
            'percentBps' => 2500,
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'alimony',
            'recipient' => 'X',
            'basisDocument' => 'Y',
            'percentBps' => 2500,
            'periodStart' => '2026-02-01',
            'periodEnd' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => 999999999,
            'kind' => 'alimony',
            'recipient' => 'X',
            'basisDocument' => 'Y',
            'percentBps' => 2500,
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/payroll/enforcement-documents', [
            'employeeId' => $employeeId,
            'kind' => 'other',
            'recipient' => 'Удаляемый',
            'basisDocument' => 'Лист',
            'fixedAmountKopecks' => 100000,
            'periodStart' => '2026-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $deleteId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendDELETE('/payroll/enforcement-documents/' . $deleteId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/enforcement-documents/' . $deleteId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendGET('/payroll/enforcement-documents?status=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendGET('/payroll/enforcement/withholdings?status=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->stage8LoginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/payroll/enforcement-documents');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/payroll/enforcement/withholdings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $this->stage8LoginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/payroll/enforcement-documents');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/enforcement/withholdings');
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
