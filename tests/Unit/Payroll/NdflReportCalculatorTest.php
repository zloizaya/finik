<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Service\NdflReportCalculator;
use Codeception\Test\Unit;

final class NdflReportCalculatorTest extends Unit
{
    public function testBuilds6NdflSectionsWarningsAndIgnoresCancelled(): void
    {
        $entries = [
            $this->entry('salary', 1, 10, '2000', '2026-02-28', '2026-03-05', 1000000, 130000, 130000, 'paid'),
            $this->entry('salary', 2, 10, '2000', '2026-04-30', '2026-05-05', 1000000, 130000, 130000, 'paid'),
            $this->entry('vacation', 3, 11, '2012', '2026-06-01', '2026-06-10', 100000, 13000, 0, 'approved'),
            $this->entry('vacation', 4, 12, '2012', '2026-06-01', null, 200000, 26000, 0, 'cancelled'),
            [
                'employeeId' => 13,
                'employeeName' => 'Legacy',
                'sourceType' => 'payroll',
                'sourceId' => 99,
                'period' => '2026-06-30',
                'incomeDate' => '2026-06-30',
                'paymentDate' => '2026-07-05',
                'incomeCode' => '2000',
                'amountKopecks' => 500000,
                'deductionKopecks' => 0,
                'taxableBaseKopecks' => 500000,
                'taxAssessedKopecks' => 65000,
                'taxWithheldKopecks' => 65000,
                'rateBps' => 1300,
                'sourceStatus' => 'paid',
                'legacy' => true,
            ],
        ];
        $report = (new NdflReportCalculator())->build6Ndfl($entries, 2026, 2);

        $this->assertSame(2026, $report['year']);
        $this->assertSame(2, $report['quarter']);
        $this->assertCount(1, $report['section1']);
        $section1 = $report['section1'][0];
        // Раздел 1 нарастающим итогом с начала года до конца 2 квартала:
        // 1 000 000 (Q1) + 1 000 000 (Q2 salary) + 100 000 (Q2 vacation) + 500 000 (legacy) = 2 600 000.
        $this->assertSame(2600000, $section1['line020']);
        $this->assertSame(338000, $section1['line040']);
        // Удержано: 130 000 (Q1) + 130 000 (Q2 salary) + 0 (vacation approved) + 65 000 (legacy paid) = 325 000.
        $this->assertSame(325000, $section1['line070']);

        // Раздел 2 только выплаты внутри 2 квартала: 05.05 (salary) и 10.06 (vacation),
        // legacy выплата 05.07 уже в 3 квартал.
        $this->assertCount(2, $report['section2']);
        $this->assertSame('2026-05-05', $report['section2'][0]['paymentDate']);
        $this->assertSame(1000000, $report['section2'][0]['amountKopecks']);
        $this->assertSame(130000, $report['section2'][0]['taxWithheldKopecks']);
        $this->assertSame('2012', $report['section2'][1]['incomeCode']);
        $this->assertSame(100000, $report['section2'][1]['amountKopecks']);
        $this->assertSame(0, $report['section2'][1]['taxWithheldKopecks']);

        $this->assertContains('legacy_payroll_payment_derived:payroll:99', $report['warnings']);
        $this->assertSame(2600000, $report['totals']['incomeKopecks']);
        $this->assertCount(4, $report['entries']);
    }

    public function testBuilds2NdflByEmployeeAndIncomeCode(): void
    {
        $entries = [
            $this->entry('salary', 1, 10, '2000', '2026-04-30', '2026-05-05', 1000000, 130000, 130000, 'paid'),
            $this->entry('vacation', 2, 10, '2012', '2026-06-01', '2026-06-10', 100000, 13000, 0, 'approved'),
            $this->entry('bonus', 3, 11, '2000', '2026-05-31', '2026-06-05', 500000, 65000, 65000, 'paid'),
            $this->entry('vacation', 4, 10, '2012', '2026-06-01', null, 200000, 26000, 0, 'cancelled'),
        ];
        $result = (new NdflReportCalculator())->build2Ndfl($entries, 2026);
        $this->assertCount(2, $result);
        $this->assertSame(1100000, $result[10]['totalIncomeKopecks']);
        $this->assertSame(143000, $result[10]['totalTaxAssessedKopecks']);
        $this->assertSame(130000, $result[10]['totalTaxWithheldKopecks']);
        $this->assertSame(2, $result[10]['entriesCount']);
        $this->assertSame('2000', $result[10]['incomeCodes'][0]['incomeCode']);
        $this->assertSame(1000000, $result[10]['incomeCodes'][0]['amountKopecks']);
        $this->assertSame('2012', $result[10]['incomeCodes'][1]['incomeCode']);
        $this->assertSame(100000, $result[10]['incomeCodes'][1]['amountKopecks']);
        $this->assertSame(500000, $result[11]['totalIncomeKopecks']);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(
        string $sourceType,
        int $sourceId,
        int $employeeId,
        string $code,
        string $incomeDate,
        ?string $paymentDate,
        int $amount,
        int $assessed,
        int $withheld,
        string $status,
    ): array {
        return [
            'employeeId' => $employeeId,
            'employeeName' => 'Сотрудник ' . $employeeId,
            'sourceType' => $sourceType,
            'sourceId' => $sourceId,
            'period' => $incomeDate,
            'incomeDate' => $incomeDate,
            'paymentDate' => $paymentDate,
            'incomeCode' => $code,
            'amountKopecks' => $amount,
            'deductionKopecks' => 0,
            'taxableBaseKopecks' => $amount,
            'taxAssessedKopecks' => $assessed,
            'taxWithheldKopecks' => $withheld,
            'rateBps' => 1300,
            'sourceStatus' => $status,
            'legacy' => false,
        ];
    }
}
