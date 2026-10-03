<?php

declare(strict_types=1);

namespace Tests\Unit\Budget;

use App\Module\Budget\Domain\ValueObject\BudgetUsage;
use Codeception\Test\Unit;

class BudgetUsageTest extends Unit
{
    public function testCalculation(): void
    {
        $u = new BudgetUsage(spent: 5000, limit: 10000, thresholdPercent: 80);
        $this->assertSame(50, $u->percent);
        $this->assertFalse($u->isThresholdExceeded());
        $u2 = new BudgetUsage(spent: 9000, limit: 10000, thresholdPercent: 80);
        $this->assertSame(90, $u2->percent);
        $this->assertTrue($u2->isThresholdExceeded());
        $u3 = new BudgetUsage(spent: 15000, limit: 10000, thresholdPercent: 80);
        $this->assertSame(150, $u3->percent);
        $this->assertTrue($u3->isThresholdExceeded());
    }
}
