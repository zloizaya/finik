<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use DateTimeImmutable;

use function bin2hex;
use function dirname;
use function exec;
use function json_decode;
use function random_bytes;

final class SickLeaveCest
{
    /** @var array<int, bool> */
    private static array $ensuredCalendars = [];

    /**
     * Больничные и связанные начисления/сотрудники чистятся общей тестовой
     * командой (каскад FK sick_leaves → employees).
     */
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii payroll:clear 2>&1');
    }

    public function previewCreateUpdateDelete(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Черновик']);
        $this->ensureStatutory($I, '2026-04-01');

        $payload = [
            'employeeId' => $employeeId,
            'certificateNumber' => 'ЭЛН-TEST-001',
            'issueDate' => '2026-04-01',
            'startDate' => '2026-04-01',
            'endDate' => '2026-04-10',
            'cause' => 'general_illness',
            'manualEarningsYear1Kopecks' => 36500000,
            'manualEarningsYear2Kopecks' => 36500000,
            'insuranceExperienceMonthsOverride' => 120,
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/sick-leaves/calculate', $payload);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'employeeId' => $employeeId,
            'employeeName' => 'Больничный Черновик',
            'certificateNumber' => 'ЭЛН-TEST-001',
            'issueDate' => '2026-04-01',
            'startDate' => '2026-04-01',
            'endDate' => '2026-04-10',
            'cause' => 'general_illness',
            'causeLabel' => 'Общее заболевание',
            'employerAmount' => 300000,
            'sfrAmount' => 700000,
            'grossAmount' => 1000000,
            'ndfl' => 130000,
            'ndflEmployer' => 39000,
            'ndflSfr' => 91000,
            'contributions' => 90000,
            'netAmount' => 261000,
            'netSfrAmount' => 609000,
            'totalNetAmount' => 870000,
            'warnings' => [
                'manual_earnings_year_2024_used',
                'manual_earnings_year_2025_used',
                'manual_experience_override_used',
            ],
        ]]);
        $I->seeResponseContainsJson(['data' => [
            'breakdown' => [
                'days' => ['totalCalendarDays' => 10, 'employerDays' => 3, 'sfrDays' => 7],
                'daily' => ['benefitKopecks' => 100000],
            ],
        ]]);

        $I->sendPOST('/payroll/sick-leaves', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $id);
        $I->seeResponseContainsJson(['data' => [
            'id' => $id,
            'employeeId' => $employeeId,
            'status' => 'draft',
            'statusLabel' => 'Черновик',
            'employerAmount' => 300000,
            'sfrAmount' => 700000,
            'ndfl' => 130000,
            'contributions' => 90000,
            'netAmount' => 261000,
        ]]);

        $I->sendPOST('/payroll/sick-leaves', $payload);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'sick_leave_certificate_duplicate']]);

        $I->sendGET('/payroll/sick-leaves?employeeId=' . $employeeId . '&status=draft&cause=general_illness&from=2026-04-01&to=2026-04-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'total' => 1,
            'items' => [[
                'id' => $id,
                'employeeId' => $employeeId,
                'certificateNumber' => 'ЭЛН-TEST-001',
                'status' => 'draft',
                'statusLabel' => 'Черновик',
                'causeLabel' => 'Общее заболевание',
                'warnings' => [
                    'manual_earnings_year_2024_used',
                    'manual_earnings_year_2025_used',
                    'manual_experience_override_used',
                ],
            ]],
        ]]);

        $I->sendGET('/payroll/sick-leaves/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'status' => 'draft']]);

        // PATCH черновика пересчитывает снимок: 5 дней = 3 работодатель + 2 СФР.
        $I->sendPATCH('/payroll/sick-leaves/' . $id, [
            'endDate' => '2026-04-05',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'endDate' => '2026-04-05',
            'status' => 'draft',
            'employerAmount' => 300000,
            'sfrAmount' => 200000,
            'grossAmount' => 500000,
            'ndfl' => 65000,
            'ndflEmployer' => 39000,
            'ndflSfr' => 26000,
            'contributions' => 90000,
            'netAmount' => 261000,
            'netSfrAmount' => 174000,
            'totalNetAmount' => 435000,
        ]]);

        // Перенос периода на более поздние даты (меняются обе границы) пересчитывает снимок.
        $I->sendPATCH('/payroll/sick-leaves/' . $id, [
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-25',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'startDate' => '2026-04-20',
            'endDate' => '2026-04-25',
            'employerAmount' => 300000,
            'sfrAmount' => 300000,
            'grossAmount' => 600000,
        ]]);

        $I->sendPATCH('/payroll/sick-leaves/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/payroll/sick-leaves/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/sick-leaves/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function validationMissingPolicyAndDuplicateCertificateOnPatch(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Валидация']);
        $this->ensureStatutory($I, '2026-05-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/sick-leaves/calculate', [
            'employeeId' => $employeeId,
            'certificateNumber' => 'NO-POLICY',
            'startDate' => '2001-01-01',
            'endDate' => '2001-01-02',
            'cause' => 'general_illness',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'payroll_policy_missing']]);

        $I->sendPOST('/payroll/sick-leaves', [
            'employeeId' => $employeeId,
            'certificateNumber' => 'BAD',
            'startDate' => '2026-05-10',
            'endDate' => '2026-05-09',
            'cause' => 'general_illness',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payroll/sick-leaves', [
            'employeeId' => $employeeId,
            'certificateNumber' => 'BAD',
            'startDate' => '2026-05-10',
            'endDate' => '2026-05-11',
            'cause' => 'invalid',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payroll/sick-leaves', [
            'employeeId' => $employeeId,
            'certificateNumber' => 'BAD',
            'startDate' => '2026-05-10',
            'endDate' => '2026-05-11',
            'cause' => 'general_illness',
            'manualEarningsYear1Kopecks' => -1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payroll/sick-leaves', [
            'employeeId' => 999999999,
            'certificateNumber' => 'NO-EMP',
            'startDate' => '2026-05-10',
            'endDate' => '2026-05-11',
            'cause' => 'general_illness',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $firstId = $this->createSickLeave($I, $employeeId, 'CERT-A', '2026-05-01', '2026-05-02');
        $secondId = $this->createSickLeave($I, $employeeId, 'CERT-B', '2026-05-03', '2026-05-04');

        $I->sendPATCH('/payroll/sick-leaves/' . $secondId, ['certificateNumber' => 'CERT-A']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'sick_leave_certificate_duplicate']]);

        $I->sendGET('/payroll/sick-leaves/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/payroll/sick-leaves?status=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/payroll/sick-leaves/' . $firstId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/payroll/sick-leaves/' . $secondId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function approveChecksOverlapAndCancelWorkflow(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Статусы']);
        $this->ensureStatutory($I, '2026-05-01');

        $firstId = $this->createSickLeave($I, $employeeId, 'CERT-STATUS-1', '2026-05-01', '2026-05-05');
        $secondId = $this->createSickLeave($I, $employeeId, 'CERT-STATUS-2', '2026-05-04', '2026-05-08');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/sick-leaves/' . $firstId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'id' => $firstId,
            'status' => 'approved',
            'statusLabel' => 'Утверждён',
            'breakdown' => ['approval' => ['overlappingPayments' => []]],
        ]]);

        $I->sendPOST('/payroll/sick-leaves/' . $secondId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'sick_leave_overlap']]);

        $I->sendPATCH('/payroll/sick-leaves/' . $firstId, ['endDate' => '2026-05-04']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/payroll/sick-leaves/' . $firstId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/sick-leaves/' . $firstId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/sick-leaves/' . $firstId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled', 'statusLabel' => 'Отменён']]);

        $I->sendPOST('/payroll/sick-leaves/' . $firstId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/payroll/sick-leaves/' . $firstId . '/approve');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // После отмены пересекающего больничного второй утверждается.
        $I->sendPOST('/payroll/sick-leaves/' . $secondId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/sick-leaves/' . $secondId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function payrollIntegrationIncludesEmployerPartAndWarnsOnPaidOverlap(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный ФОТ']);
        $this->ensureStatutory($I, '2026-06-01');

        $sickLeaveId = $this->createSickLeave(
            $I,
            $employeeId,
            'CERT-PAY-1',
            '2026-06-10',
            '2026-06-19',
            manualEarningsYear1: 36500000,
            manualEarningsYear2: 36500000,
            experienceMonths: 120,
        );
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll/sick-leaves/' . $sickLeaveId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-06-01',
            'periodEnd' => '2026-06-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1066284,
            'ndfl' => 138617,
            'contributions' => 319885,
            'netAmount' => 927667,
            'breakdown' => [
                'days' => [
                    'totalWorkingDaysInMonth' => 30,
                    'absentWorkingDays' => 10,
                    'sickLeaveWorkingDays' => 10,
                    'workedWorkingDays' => 20,
                ],
                'bases' => [
                    'gross' => 1066284,
                    'taxableIncome' => 1066284,
                    'contributionBase' => 1066284,
                    'sickLeaveEmployer' => 300000,
                    'sfrInformational' => 700000,
                ],
                'sfrInformational' => [
                    'amount' => 700000,
                    'includedInGross' => false,
                ],
                'sickLeaves' => [[
                    'sickLeaveId' => $sickLeaveId,
                    'certificateNumber' => 'CERT-PAY-1',
                    'employerAmount' => 300000,
                    'sfrAmount' => 700000,
                ]],
            ],
        ]]);
        $payment = json_decode($I->grabResponse(), true)['data'] ?? [];
        $lineCodes = array_column($payment['breakdown']['lines'] ?? [], 'code');
        $I->assertContains('sick_leave_employer', $lineCodes);
        $I->assertSame(766284, $payment['breakdown']['salary']['proratedKopecks'] ?? null);

        $walletId = $this->createWallet($I, 'Больничный Кошелёк ' . $this->token());
        $I->sendPOST('/payroll/' . $paymentId . '/pay', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $transactionId = (int) ($I->grabDataFromResponseByJsonPath('$.data.transactionId')[0] ?? 0);
        $I->assertGreaterThan(0, $transactionId);

        // Второй больничный пересекает выплаченное начисление: утверждается
        // с предупреждением, но выплаченное начисление не пересчитывается.
        $overlapId = $this->createSickLeave($I, $employeeId, 'CERT-PAY-2', '2026-06-20', '2026-06-25');
        $I->sendPOST('/payroll/sick-leaves/' . $overlapId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $approved = json_decode($I->grabResponse(), true)['data'] ?? [];
        $warnings = $approved['warnings'] ?? [];
        $I->assertNotEmpty($warnings);
        $I->assertStringContainsString('overlaps_paid_payroll_payment:' . $paymentId, implode(' | ', $warnings));
        $overlapping = $approved['breakdown']['approval']['overlappingPayments'] ?? [];
        $I->assertSame($paymentId, $overlapping[0]['paymentId'] ?? null);
        $I->assertSame('paid', $overlapping[0]['status'] ?? null);

        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'status' => 'paid',
            'grossAmount' => 1066284,
            'ndfl' => 138617,
            'contributions' => 319885,
            'netAmount' => 927667,
        ]]);

        $I->sendPOST('/payroll/sick-leaves/' . $overlapId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['error_data' => ['code' => 'sick_leave_in_paid_payroll']]);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function recalculatingCalculatedPaymentIncludesApprovedSickLeave(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Пересчёт']);
        $this->ensureStatutory($I, '2026-07-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-07-01',
            'periodEnd' => '2026-07-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 1149425, 'ndfl' => 149425]]);

        $sickLeaveId = $this->createSickLeave(
            $I,
            $employeeId,
            'CERT-RECALC',
            '2026-07-10',
            '2026-07-19',
            manualEarningsYear1: 36500000,
            manualEarningsYear2: 36500000,
            experienceMonths: 120,
        );
        $I->sendPOST('/payroll/sick-leaves/' . $sickLeaveId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payroll/' . $paymentId . '/recalculate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1078642,
            'ndfl' => 140223,
            'contributions' => 323593,
            'netAmount' => 938419,
            'breakdown' => [
                'days' => [
                    'totalWorkingDaysInMonth' => 31,
                    'absentWorkingDays' => 10,
                    'sickLeaveWorkingDays' => 10,
                    'workedWorkingDays' => 21,
                ],
                'bases' => ['sickLeaveEmployer' => 300000, 'sfrInformational' => 700000],
            ],
        ]]);
    }

    public function approvingSickLeaveRecalculatesExistingAccrualAndReportAndCancelRemovesIt(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Автопересчёт']);
        $this->ensureStatutory($I, '2026-07-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', [
            'employeeId' => $employeeId,
            'periodStart' => '2026-07-01',
            'periodEnd' => '2026-07-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 1149425, 'ndfl' => 149425, 'contributions' => 344828, 'netAmount' => 1000000]]);

        $sickLeaveId = $this->createSickLeave(
            $I,
            $employeeId,
            'CERT-AUTO-RECALC',
            '2026-07-10',
            '2026-07-19',
            manualEarningsYear1: 36500000,
            manualEarningsYear2: 36500000,
            experienceMonths: 120,
        );

        // Черновик не влияет на начисление и отчёт.
        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 1149425, 'ndfl' => 149425]]);

        $I->sendPOST('/payroll/sick-leaves/' . $sickLeaveId . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);

        // Утверждение автоматически пересчитало существующее рассчитанное начисление.
        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1078642,
            'ndfl' => 140223,
            'contributions' => 323593,
            'netAmount' => 938419,
        ]]);

        // Отчёт по ФОТ видит пересчитанное начисление, KPI совпадают с таблицей.
        $I->sendGET('/reports/payroll?from=2026-07-01&to=2026-07-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $report = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertSame(1078642, $report['gross'] ?? null);
        $I->assertSame(140223, $report['ndfl'] ?? null);
        $I->assertSame(323593, $report['contributions'] ?? null);
        $I->assertSame(938419, $report['net'] ?? null);
        $I->assertSame(0, $report['deduction'] ?? null);
        $I->assertSame(938419, $report['payable'] ?? null);
        $I->assertSame(1402235, $report['total'] ?? null);
        $I->assertSame(1402235, $report['totalCost'] ?? null);
        $I->assertSame(1, $report['paymentsCount'] ?? null);
        $I->assertSame(1078642, $report['byEmployee'][0]['gross'] ?? null);
        $I->assertSame(938419, $report['byEmployee'][0]['net'] ?? null);
        $I->assertSame(1402235, $report['byEmployee'][0]['total'] ?? null);

        // Повторный пересчёт идемпотентен и не создаёт дубликатов.
        $I->sendPOST('/payroll/' . $paymentId . '/recalculate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['grossAmount' => 1078642, 'ndfl' => 140223, 'netAmount' => 938419]]);
        $I->sendGET('/payroll?employeeId=' . $employeeId . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = json_decode($I->grabResponse(), true)['data']['items'] ?? [];
        $I->assertCount(1, $items);

        // Отмена утверждённого больничного убирает его из начисления и отчёта.
        $I->sendPOST('/payroll/sick-leaves/' . $sickLeaveId . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/payroll/' . $paymentId);
        $I->seeResponseContainsJson(['data' => [
            'grossAmount' => 1149425,
            'ndfl' => 149425,
            'contributions' => 344828,
            'netAmount' => 1000000,
        ]]);
        $I->sendGET('/reports/payroll?from=2026-07-01&to=2026-07-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $reportAfterCancel = json_decode($I->grabResponse(), true)['data'] ?? [];
        $I->assertSame(1149425, $reportAfterCancel['gross'] ?? null);
        $I->assertSame(149425, $reportAfterCancel['ndfl'] ?? null);
        $I->assertSame(344828, $reportAfterCancel['contributions'] ?? null);
        $I->assertSame(1000000, $reportAfterCancel['net'] ?? null);
        $I->assertSame(0, $reportAfterCancel['deduction'] ?? null);
        $I->assertSame(1000000, $reportAfterCancel['payable'] ?? null);
        $I->assertSame(1494253, $reportAfterCancel['total'] ?? null);
        $I->assertSame(1494253, $reportAfterCancel['totalCost'] ?? null);
    }

    public function autoAverageFromTwoPriorYears(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный Авто']);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/profiles/' . $employeeId, ['insuranceExperienceMonths' => 24]);
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach (['2024-01-15', '2025-01-15', '2026-03-01'] as $date) {
            $this->ensurePolicyForDate($I, $date, $this->basePolicyConfig());
            $this->ensureCalendar($I, (int) substr($date, 0, 4));
        }

        foreach ([['2024-01-01', '2024-01-31'], ['2025-01-01', '2025-01-31']] as [$from, $to]) {
            $I->sendPOST('/payroll', [
                'employeeId' => $employeeId,
                'periodStart' => $from,
                'periodEnd' => $to,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
        }

        $I->sendPOST('/payroll/sick-leaves/calculate', [
            'employeeId' => $employeeId,
            'certificateNumber' => 'CERT-AUTO',
            'startDate' => '2026-03-01',
            'endDate' => '2026-03-01',
            'cause' => 'general_illness',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        // 2 × 1 000 000 / 730 = 2 739,73 → 2 740; стаж 24 мес → 60 % = 1 644.
        $I->seeResponseContainsJson(['data' => [
            'employerAmount' => 1889,
            'sfrAmount' => 0,
            'grossAmount' => 1889,
            'ndfl' => 246,
            'contributions' => 567,
            'netAmount' => 1643,
            'warnings' => [],
            'breakdown' => [
                'reference' => [
                    'year1' => [
                        'year' => 2024,
                        'earningsKopecks' => 1149425,
                        'manual' => false,
                    ],
                    'year2' => [
                        'year' => 2025,
                        'earningsKopecks' => 1149425,
                        'manual' => false,
                    ],
                    'averageDailyKopecks' => 3149,
                ],
                'experience' => [
                    'months' => 24,
                    'source' => 'profile',
                    'rateBps' => 6000,
                ],
                'daily' => ['benefitKopecks' => 1889],
            ],
        ]]);
    }

    public function rbacManagerForbiddenAccountantAllowed(ApiTester $I): void
    {
        $employeeId = $this->makeEmployee($I, ['fullName' => 'Больничный RBAC']);
        $this->ensureStatutory($I, '2026-08-01');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $validPreview = [
            'employeeId' => $employeeId,
            'certificateNumber' => 'CERT-RBAC',
            'startDate' => '2026-08-01',
            'endDate' => '2026-08-03',
            'cause' => 'general_illness',
        ];

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/payroll/sick-leaves');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/sick-leaves/calculate', $validPreview);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/payroll/sick-leaves', $validPreview);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/payroll/sick-leaves');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/sick-leaves/calculate', $validPreview);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/sick-leaves', $validPreview);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->sendPOST('/payroll/sick-leaves/' . $id . '/approve');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/payroll/sick-leaves/' . $id . '/cancel');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function makeEmployee(ApiTester $I, array $fields = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', $fields + [
            'fullName' => 'Сотрудник ' . $this->token(),
            'position' => 'Специалист',
            'hireDate' => '2020-01-01',
            'salary' => 1000000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function createSickLeave(
        ApiTester $I,
        int $employeeId,
        string $certificateNumber,
        string $startDate,
        string $endDate,
        ?int $manualEarningsYear1 = 36500000,
        ?int $manualEarningsYear2 = 36500000,
        ?int $experienceMonths = 120,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $payload = [
            'employeeId' => $employeeId,
            'certificateNumber' => $certificateNumber,
            'issueDate' => $startDate,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'cause' => 'general_illness',
        ];
        if ($manualEarningsYear1 !== null) {
            $payload['manualEarningsYear1Kopecks'] = $manualEarningsYear1;
        }
        if ($manualEarningsYear2 !== null) {
            $payload['manualEarningsYear2Kopecks'] = $manualEarningsYear2;
        }
        if ($experienceMonths !== null) {
            $payload['insuranceExperienceMonthsOverride'] = $experienceMonths;
        }
        $I->sendPOST('/payroll/sick-leaves', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function createWallet(ApiTester $I, string $name): int
    {
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function ensureStatutory(ApiTester $I, string $date): void
    {
        $this->ensurePolicyForDate($I, $date);
        $this->ensureCalendar($I, (int) substr($date, 0, 4));
    }

    private function ensurePolicyForDate(ApiTester $I, string $date, ?array $config = null): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = json_decode($I->grabResponse(), true)['data'] ?? [];

        $effective = substr($date, 0, 4) . '-01-01';
        $activeExists = false;
        $sameDateId = null;
        foreach ($items as $policy) {
            if (($policy['status'] ?? '') === 'active' && (string) ($policy['effectiveFrom'] ?? '') <= $date) {
                $activeExists = true;
            }
            if (($policy['effectiveFrom'] ?? '') === $effective) {
                $sameDateId = (int) $policy['id'];
            }
        }

        if ($config === null && $activeExists) {
            return;
        }

        $payload = [
            'name' => 'Тестовая политика ' . substr($date, 0, 4),
            'effectiveFrom' => $effective,
            'status' => 'active',
            'config' => $config ?? $this->basePolicyConfig(),
        ];
        if ($sameDateId !== null) {
            $I->sendPATCH('/payroll/policies/' . $sameDateId, $payload);
            $I->seeResponseCodeIs(HttpCode::OK);
        } else {
            $I->sendPOST('/payroll/policies', $payload);
            $I->seeResponseCodeIs(HttpCode::CREATED);
        }
    }

    private function ensureCalendar(ApiTester $I, int $year): void
    {
        if (isset(self::$ensuredCalendars[$year])) {
            return;
        }

        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = [
                'date' => $cursor->format('Y-m-d'),
                'isWorking' => true,
                'note' => null,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/calendars/' . $year, ['days' => $days]);
        $I->seeResponseCodeIs(HttpCode::OK);
        self::$ensuredCalendars[$year] = true;
    }

    /**
     * @return array<string, mixed>
     */
    private function basePolicyConfig(): array
    {
        return [
            'ndflBrackets' => [
                ['upToKopecks' => 240000000, 'rateBps' => 1300],
                ['upToKopecks' => 500000000, 'rateBps' => 1500],
                ['upToKopecks' => 2000000000, 'rateBps' => 1800],
                ['upToKopecks' => null, 'rateBps' => 2200],
            ],
            'contributionBaseLimitKopecks' => 222500000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
            'nonResidentNdflBps' => 3000,
            'sickLeaveEmployerPaidDays' => 3,
            'sickLeaveBaseLimits' => [
                ['year' => 2024, 'limitKopecks' => 222500000],
                ['year' => 2025, 'limitKopecks' => 266700000],
            ],
            'sickLeaveExperienceRules' => [
                ['maxExperienceMonths' => 59, 'rateBps' => 6000],
                ['maxExperienceMonths' => 95, 'rateBps' => 8000],
                ['maxExperienceMonths' => null, 'rateBps' => 10000],
            ],
            'sickLeaveCauseRatesBps' => [
                'work_injury' => 10000,
                'childcare' => 10000,
            ],
        ];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function token(): string
    {
        return bin2hex(random_bytes(4));
    }
}
