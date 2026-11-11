<?php

declare(strict_types=1);

namespace App\Tests\Unit\Invoice;

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;

final class InvoiceDealLinkTest extends Unit
{
    public function testStoresAndClearsDealId(): void
    {
        $invoice = new Invoice(
            'СЧ-2026-0001',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100_00,
            dealId: 42,
        );

        $this->assertSame(42, $invoice->getDealId());

        $invoice->changeDealId(null);
        $this->assertNull($invoice->getDealId());
    }

    public function testRejectsNonPositiveDealId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Invoice(
            'СЧ-2026-0001',
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100_00,
            dealId: 0,
        );
    }
}
