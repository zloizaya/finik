<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Codeception\Util\HttpCode;
use DateTimeImmutable;

use function bin2hex;
use function dirname;
use function exec;
use function json_decode;
use function random_bytes;

trait PayrollStage8Helper
{
    /** @var array<int, bool> */
    private static array $stage8Calendars = [];

    private function stage8Clean(): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii payroll:clear 2>&1');
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function stage8Employee(ApiTester $I, array $fields = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', $fields + [
            'fullName' => 'Сотрудник Этап8 ' . bin2hex(random_bytes(4)),
            'position' => 'Специалист',
            'hireDate' => '2020-01-01',
            'salary' => 1000000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function stage8Wallet(ApiTester $I, string $name = 'Кошелёк'): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => $name . ' ' . bin2hex(random_bytes(3)), 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function stage8Policy(ApiTester $I, string $date, array $overrides = []): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/payroll/policies');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        $effective = substr($date, 0, 4) . '-01-01';
        $existingId = null;
        foreach ($items as $policy) {
            if (($policy['effectiveFrom'] ?? '') === $effective) {
                $existingId = (int) $policy['id'];
                break;
            }
        }
        $payload = [
            'name' => 'Политика этапа 8 ' . substr($date, 0, 4),
            'effectiveFrom' => $effective,
            'status' => 'active',
            'config' => $this->stage8PolicyConfig($overrides),
        ];
        if ($existingId !== null) {
            $I->sendPATCH('/payroll/policies/' . $existingId, $payload);
            $I->seeResponseCodeIs(HttpCode::OK);
        } else {
            $I->sendPOST('/payroll/policies', $payload);
            $I->seeResponseCodeIs(HttpCode::CREATED);
        }
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function stage8PolicyConfig(array $overrides = []): array
    {
        return array_merge([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 222500000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510],
            ],
            'mrotKopecks' => 0,
            'districtCoefficientBps' => 10000,
            'nonResidentNdflBps' => 3000,
            'sickLeaveEmployerPaidDays' => 3,
            'sickLeaveBaseLimits' => [
                ['year' => 2024, 'limitKopecks' => 1000000000],
                ['year' => 2025, 'limitKopecks' => 1000000000],
            ],
            'benefitBaseLimits' => [
                ['year' => 2024, 'limitKopecks' => 1000000000],
                ['year' => 2025, 'limitKopecks' => 1000000000],
            ],
            'benefitDenominatorDays' => 730,
            'maternityDaysDefault' => 140,
            'maternityDaysComplicated' => 156,
            'maternityDaysMultiple' => 194,
            'childcareRateBps' => 4000,
            'childcareMinFirstKopecks' => 0,
            'childcareMinSecondKopecks' => 0,
            'childcareMaxKopecks' => 0,
            'severanceAverageMonths' => 12,
            'severanceDefaultDays' => 30,
            'severanceDefaultMultiplierBps' => 10000,
            'severanceExemptMonths' => 3,
            'severanceExemptLimitKopecks' => null,
            'annualVacationDays' => 28,
            'enforcementMaxWithholdingBps' => 5000,
            'enforcementMaxWithholdingArrearsBps' => 7000,
            'benefitEmployerNdflTaxable' => true,
            'benefitEmployerContributionBase' => true,
            'vacationExcludedLineCodes' => ['sick_leave_employer', 'vacation'],
            'vacationExcludedPaymentIds' => [],
            'vacationExcludedPeriods' => [],
            'vacationAverageMonths' => 12,
            'vacationAverageDaysTenths' => 293,
        ], $overrides);
    }

    private function stage8Calendar(ApiTester $I, int $year): void
    {
        if (isset(self::$stage8Calendars[$year])) {
            return;
        }
        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        while ($cursor <= $end) {
            $days[] = ['date' => $cursor->format('Y-m-d'), 'isWorking' => true, 'note' => null];
            $cursor = $cursor->modify('+1 day');
        }
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPUT('/payroll/calendars/' . $year, ['days' => $days]);
        $I->seeResponseCodeIs(HttpCode::OK);
        self::$stage8Calendars[$year] = true;
    }

    private function stage8Payroll(ApiTester $I, int $employeeId, string $start, string $end): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payroll', ['employeeId' => $employeeId, 'periodStart' => $start, 'periodEnd' => $end]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function stage8HrOrder(
        ApiTester $I,
        int $employeeId,
        string $type,
        string $date,
        array $payload = [],
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/hr-orders', [
            'type' => $type,
            'number' => 'ПР-8-' . bin2hex(random_bytes(3)),
            'date' => $date,
            'employeeId' => $employeeId,
            'payload' => $payload,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function stage8LoginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);

        return $token;
    }
}
