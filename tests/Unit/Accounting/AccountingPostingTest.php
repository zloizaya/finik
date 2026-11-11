<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\ValueObject\PostingDraft;
use App\Module\Accounting\Domain\ValueObject\PostingLine;
use App\Tests\Unit\Accounting\Support\PostingFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class AccountingPostingTest extends Unit
{
    use PostingFixture;

    protected function _before(): void
    {
        $this->setUpAccounting();
    }

    public function testCreateDraftPersistsBalancedEntry(): void
    {
        $draft = new PostingDraft(
            new DateTimeImmutable('2026-11-05'),
            'Ручная проводка',
            [
                new PostingLine($this->accountId('62.01'), debit: 100_00, currency: 'RUB'),
                new PostingLine($this->accountId('90.01'), credit: 100_00, currency: 'RUB'),
            ],
            AccountingEventType::Manual,
        );

        $entry = $this->postingService->createDraft($draft);
        $entryId = $entry->getId();

        $this->assertNotNull($entryId);
        $this->assertSame(EntryStatus::Draft, $entry->getStatus());
        $this->assertCount(2, $this->entries->findLines($entryId));
    }

    public function testCreateDraftRejectsUnbalancedEntry(): void
    {
        $draft = new PostingDraft(
            new DateTimeImmutable('2026-11-05'),
            'Кривая проводка',
            [
                new PostingLine($this->accountId('62.01'), debit: 100_00, currency: 'RUB'),
                new PostingLine($this->accountId('90.01'), credit: 90_00, currency: 'RUB'),
            ],
        );

        $this->expectException(AccountingValidationException::class);

        try {
            $this->postingService->createDraft($draft);
        } finally {
            $this->assertSame([], $this->entries->items);
        }
    }

    public function testCreateDraftRejectsInactiveAccount(): void
    {
        $account = $this->accounts->findByCode('62.01');
        $this->assertNotNull($account);
        $account->deactivate();

        $draft = new PostingDraft(
            new DateTimeImmutable('2026-11-05'),
            'Неактивный счёт',
            [
                new PostingLine($this->accountId('62.01'), debit: 100_00, currency: 'RUB'),
                new PostingLine($this->accountId('90.01'), credit: 100_00, currency: 'RUB'),
            ],
        );

        $this->expectException(AccountingValidationException::class);
        $this->postingService->createDraft($draft);
    }

    public function testPostMovesDraftToPosted(): void
    {
        $entry = $this->createManualEntry();
        $posted = $this->postingService->post((int) $entry->getId());

        $this->assertSame(EntryStatus::Posted, $posted->getStatus());
        $this->assertNotNull($posted->getPostedAt());
    }

    public function testPostRejectsAlreadyPostedEntry(): void
    {
        $entry = $this->createManualEntry();
        $this->postingService->post((int) $entry->getId());

        $this->expectException(AccountingConflictException::class);
        $this->postingService->post((int) $entry->getId());
    }

    public function testPostForEventIsIdempotentBySource(): void
    {
        $first = $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            42,
            ['amount' => 120_00, 'currency' => 'RUB'],
        );
        $second = $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            42,
            ['amount' => 120_00, 'currency' => 'RUB'],
        );

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame($first->getId(), $second->getId());
        $this->assertSame(EntryStatus::Posted, $first->getStatus());
        $this->assertCount(1, $this->entries->items);
    }

    public function testPostForEventUsesPaymentIdForIdempotency(): void
    {
        $first = $this->postingService->postForEvent(
            AccountingEventType::InvoicePaymentRegistered,
            'invoice_payment',
            101,
            ['amount' => 50_00, 'currency' => 'RUB'],
        );
        $second = $this->postingService->postForEvent(
            AccountingEventType::InvoicePaymentRegistered,
            'invoice_payment',
            102,
            ['amount' => 50_00, 'currency' => 'RUB'],
        );

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertNotSame($first->getId(), $second->getId());
        $this->assertCount(2, $this->entries->items);
    }

    public function testPostForEventSkipsInactiveRule(): void
    {
        $entry = $this->postingService->postForEvent(
            AccountingEventType::DealWon,
            'deal',
            7,
            ['amount' => 100_00, 'currency' => 'RUB'],
        );

        $this->assertNull($entry);
        $this->assertSame([], $this->entries->items);
    }

    public function testPostForEventAppliesVatWhenRuleEnabled(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);
        $rule->changeVat($this->accountId('68.02'), 2000, true);

        $entry = $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            55,
            ['amount' => 120_000, 'currency' => 'RUB'],
        );

        $this->assertNotNull($entry);
        $lines = $this->entries->findLines((int) $entry->getId());
        $this->assertCount(3, $lines);

        $byAccount = [];
        foreach ($lines as $line) {
            $byAccount[$line->getAccountId()] = $line;
        }

        $this->assertSame(120_000, $byAccount[$this->accountId('62.01')]->getDebit());
        $this->assertSame(100_000, $byAccount[$this->accountId('90.01')]->getCredit());
        $this->assertSame(20_000, $byAccount[$this->accountId('68.02')]->getCredit());
    }

    public function testReverseCreatesMirroredEntryAndMarksOriginal(): void
    {
        $entry = $this->createManualEntry();
        $this->postingService->post((int) $entry->getId());

        $reversal = $this->postingService->reverse((int) $entry->getId());

        $this->assertSame(EntryStatus::Reversed, $entry->getStatus());
        $this->assertSame(EntryStatus::Posted, $reversal->getStatus());
        $this->assertSame($entry->getId(), $reversal->getReversalOfId());

        $originalLines = $this->entries->findLines((int) $entry->getId());
        $reversalLines = $this->entries->findLines((int) $reversal->getId());

        $this->assertCount(2, $reversalLines);
        foreach ($originalLines as $index => $originalLine) {
            $this->assertSame($originalLine->getDebit(), $reversalLines[$index]->getCredit());
            $this->assertSame($originalLine->getCredit(), $reversalLines[$index]->getDebit());
        }
    }

    public function testReverseRejectsDraft(): void
    {
        $entry = $this->createManualEntry();

        $this->expectException(AccountingConflictException::class);
        $this->postingService->reverse((int) $entry->getId());
    }

    private function createManualEntry(): \App\Module\Accounting\Domain\Entity\AccountingEntry
    {
        return $this->postingService->createDraft(new PostingDraft(
            new DateTimeImmutable('2026-11-05'),
            'Ручная проводка',
            [
                new PostingLine($this->accountId('50'), debit: 500_00, currency: 'RUB'),
                new PostingLine($this->accountId('51'), credit: 500_00, currency: 'RUB'),
            ],
        ));
    }
}
