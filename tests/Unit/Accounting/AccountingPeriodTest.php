<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Enum\PeriodStatus;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\ValueObject\PostingDraft;
use App\Module\Accounting\Domain\ValueObject\PostingLine;
use App\Tests\Unit\Accounting\Support\PostingFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class AccountingPeriodTest extends Unit
{
    use PostingFixture;

    protected function _before(): void
    {
        $this->setUpAccounting();
    }

    public function testCloseRejectsPeriodWithDraftEntries(): void
    {
        $period = new AccountingPeriod('2026-11');
        $this->periods->save($period);

        $this->postingService->createDraft($this->draft());

        $this->expectException(AccountingConflictException::class);
        $this->periodService->close((int) $period->getId());
    }

    public function testCloseAndReopenPeriod(): void
    {
        $period = new AccountingPeriod('2026-11');
        $this->periods->save($period);

        $entry = $this->postingService->createDraft($this->draft());
        $this->postingService->post((int) $entry->getId());

        $closed = $this->periodService->close((int) $period->getId(), 7);
        $this->assertSame(PeriodStatus::Closed, $closed->getStatus());
        $this->assertSame(7, $closed->getClosedBy());

        $reopened = $this->periodService->reopen((int) $period->getId(), 7);
        $this->assertSame(PeriodStatus::Open, $reopened->getStatus());
        $this->assertNull($reopened->getClosedBy());
    }

    public function testCloseIsIdempotent(): void
    {
        $period = new AccountingPeriod('2026-11');
        $this->periods->save($period);

        $this->periodService->close((int) $period->getId());
        $second = $this->periodService->close((int) $period->getId());

        $this->assertSame(PeriodStatus::Closed, $second->getStatus());
    }

    public function testAssertOpenThrowsForClosedPeriod(): void
    {
        $period = new AccountingPeriod('2026-11');
        $period->close();
        $this->periods->save($period);

        $this->expectException(AccountingConflictException::class);
        $this->periodService->assertOpen(new DateTimeImmutable('2026-11-15'));
    }

    public function testFindByIdThrowsForUnknownPeriod(): void
    {
        $this->expectException(AccountingNotFoundException::class);
        $this->periodService->findById(999);
    }

    private function draft(): PostingDraft
    {
        return new PostingDraft(
            new DateTimeImmutable('2026-11-05'),
            'Тест периода',
            [
                new PostingLine($this->accountId('62.01'), debit: 100_00, currency: 'RUB'),
                new PostingLine($this->accountId('90.01'), credit: 100_00, currency: 'RUB'),
            ],
        );
    }
}
