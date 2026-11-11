<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Tests\Unit\Accounting\Support\PostingFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class AccountingRetryTest extends Unit
{
    use PostingFixture;

    protected function _before(): void
    {
        $this->setUpAccounting();
    }

    public function testClosedPeriodStoresFailedEntryAndRetryPostsItAfterReopen(): void
    {
        $period = new AccountingPeriod('2026-11');
        $period->close();
        $this->periods->save($period);

        $entry = $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            5,
            [
                'amount' => 120_00,
                'currency' => 'RUB',
                'entryDate' => new DateTimeImmutable('2026-11-05'),
            ],
        );

        $this->assertNotNull($entry);
        $this->assertSame(EntryStatus::Failed, $entry->getStatus());
        $this->assertStringContainsString('closed', (string) $entry->getErrorMessage());
        $this->assertCount(2, $this->entries->findLines((int) $entry->getId()));

        // Период открыт — повторная попытка переводит failed → posted.
        $period->reopen();
        $this->periods->save($period);

        $posted = $this->postingService->post((int) $entry->getId());

        $this->assertSame(EntryStatus::Posted, $posted->getStatus());
        $this->assertNull($posted->getErrorMessage());
        $this->assertCount(0, $this->entries->findFailed());
    }

    public function testRetryKeepsFailedWhenPeriodStillClosed(): void
    {
        $period = new AccountingPeriod('2026-11');
        $period->close();
        $this->periods->save($period);

        $entry = $this->postingService->postForEvent(
            AccountingEventType::InvoicePaymentRegistered,
            'invoice_payment',
            77,
            [
                'amount' => 10_00,
                'currency' => 'RUB',
                'entryDate' => new DateTimeImmutable('2026-11-10'),
            ],
        );
        $this->assertNotNull($entry);
        $this->assertSame(EntryStatus::Failed, $entry->getStatus());

        try {
            $this->postingService->post((int) $entry->getId());
            $this->fail('Expected period closed conflict.');
        } catch (\App\Module\Accounting\Domain\Exception\AccountingConflictException) {
            // expected
        }

        $this->assertSame(EntryStatus::Failed, $entry->getStatus());
        $this->assertCount(1, $this->entries->findFailed());
    }

    public function testRetryRequiresActiveAccounts(): void
    {
        $account = $this->accounts->findByCode('62.01');
        $this->assertNotNull($account);
        $account->deactivate();

        $entry = $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            8,
            [
                'amount' => 100_00,
                'currency' => 'RUB',
                'entryDate' => new DateTimeImmutable('2026-11-10'),
            ],
        );

        $this->assertNotNull($entry);
        $this->assertSame(EntryStatus::Failed, $entry->getStatus());

        $this->expectException(\App\Module\Accounting\Domain\Exception\AccountingValidationException::class);

        try {
            $this->postingService->post((int) $entry->getId());
        } finally {
            $this->assertSame(EntryStatus::Failed, $entry->getStatus());
        }
    }
}
