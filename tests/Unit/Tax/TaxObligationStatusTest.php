<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tax;

use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class TaxObligationStatusTest extends Unit
{
    public function testMarkPaidSetsTransactionAndDateWithoutAmountChange(): void
    {
        $obligation = $this->obligation(100000);
        $obligation->markPaid(42, new DateTimeImmutable('2026-04-28'));

        $this->assertSame(TaxObligationStatus::Paid, $obligation->getStatus());
        $this->assertSame(42, $obligation->getTransactionId());
        $this->assertSame('2026-04-28', $obligation->getPaidAt()?->format('Y-m-d'));
        $this->assertSame(100000, $obligation->getAmount());
    }

    public function testCancelAndOverdueKeepAmount(): void
    {
        $obligation = $this->obligation(50000);
        $obligation->cancel();
        $this->assertSame(TaxObligationStatus::Cancelled, $obligation->getStatus());

        $obligation->markOverdue();
        $this->assertSame(TaxObligationStatus::Overdue, $obligation->getStatus());
        $this->assertSame(50000, $obligation->getAmount());
    }

    private function obligation(int $amount): TaxObligation
    {
        return new TaxObligation(
            TaxObligationKind::Other,
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-03-31'),
            new DateTimeImmutable('2026-04-28'),
            $amount,
        );
    }
}
