<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Service\EnforcementCalculator;
use App\Module\Payroll\Domain\ValueObject\EnforcementDocumentInfo;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class EnforcementCalculatorTest extends Unit
{
    public function testPriorityCapsAndArrearsCarry(): void
    {
        $calculator = new EnforcementCalculator();
        $config = $this->config();
        $docs = [
            $this->doc(1, 2500, null, 1),
            $this->doc(2, 5000, null, 2),
        ];

        $first = $calculator->calculate(1000000, $docs, [], $config);
        // Кап 50% = 500 000: приоритет 1 получает 250 000, приоритет 2 — 250 000,
        // долг по второму = 500 000 − 250 000 = 250 000.
        $this->assertSame(500000, $first->totalDeduction);
        $this->assertSame(5000, $first->capBps);
        $this->assertSame(250000, $first->items[0]['withheldAmount']);
        $this->assertSame(250000, $first->items[1]['withheldAmount']);
        $this->assertSame(250000, $first->items[1]['arrearsAfter']);
        $this->assertContains('enforcement_cap_applied', $first->warnings);

        $second = $calculator->calculate(1000000, $docs, [1 => 0, 2 => 250000], $config);
        // Есть долг → кап 70% = 700 000. Приоритет 1 — 250 000; приоритет 2
        // требует 500 000 + 250 000 долга = 750 000, удержано 450 000, долг 300 000.
        $this->assertSame(700000, $second->totalDeduction);
        $this->assertSame(7000, $second->capBps);
        $this->assertSame(750000, $second->items[1]['claimedAmount']);
        $this->assertSame(450000, $second->items[1]['withheldAmount']);
        $this->assertSame(300000, $second->items[1]['arrearsAfter']);
    }

    public function testSamePriorityProportionalSplitAndDocumentCap(): void
    {
        $calculator = new EnforcementCalculator();
        $config = $this->config();
        $docs = [
            $this->doc(1, 4000, null, 1),
            $this->doc(2, 4000, null, 1),
            $this->doc(3, 2500, null, 1),
        ];
        $result = $calculator->calculate(1000000, $docs, [], $config);
        $this->assertSame(500000, $result->totalDeduction);
        $sum = 0;
        foreach ($result->items as $item) {
            $sum += (int) $item['withheldAmount'];
            $this->assertGreaterThanOrEqual(0, (int) $item['withheldAmount']);
        }
        $this->assertSame(500000, $sum);
        // Доли пропорциональны 400/400/250, а не очерёдности id.
        $this->assertGreaterThan($result->items[2]['withheldAmount'], $result->items[0]['withheldAmount']);
        $this->assertSame($result->items[0]['withheldAmount'], $result->items[1]['withheldAmount']);

        $fixed = $calculator->calculate(1000000, [$this->doc(5, null, 300000, 1, 2000)], [], $config);
        $this->assertSame(200000, $fixed->totalDeduction);
        $this->assertSame(200000, $fixed->items[0]['withheldAmount']);
        $this->assertSame(100000, $fixed->items[0]['arrearsAfter']);
    }

    public function testZeroBaseAndNoDocuments(): void
    {
        $calculator = new EnforcementCalculator();
        $this->assertSame(0, $calculator->calculate(0, [$this->doc(1, 2500, null, 1)], [], $this->config())->totalDeduction);
        $this->assertSame(0, $calculator->calculate(1000000, [], [], $this->config())->totalDeduction);
    }

    private function config(): PayrollPolicyConfig
    {
        return PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [['upToKopecks' => null, 'rateBps' => 1300]],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 1510]],
            'enforcementMaxWithholdingBps' => 5000,
            'enforcementMaxWithholdingArrearsBps' => 7000,
        ]);
    }

    private function doc(
        int $id,
        ?int $percentBps,
        ?int $fixed,
        int $priority,
        ?int $maxWithholdingBps = null,
    ): EnforcementDocumentInfo {
        return new EnforcementDocumentInfo(
            $id,
            'alimony',
            $percentBps,
            $fixed,
            $priority,
            $maxWithholdingBps,
            new DateTimeImmutable('2026-01-01'),
            null,
        );
    }
}
