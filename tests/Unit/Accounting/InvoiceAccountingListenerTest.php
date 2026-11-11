<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Application\Listener\InvoiceAccountingListener;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Psr\Log\NullLogger;

final class InvoiceAccountingListenerTest extends Unit
{
    public function testInvoiceCreatedPostsByRule(): void
    {
        $invoice = $this->invoice();
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->once())
            ->method('postForEvent')
            ->with(
                AccountingEventType::InvoiceCreated,
                'invoice',
                5,
                $this->callback(static function (array $context): bool {
                    return $context['amount'] === 120_00
                        && $context['currency'] === 'RUB'
                        && $context['dealId'] === 9
                        && $context['entryDate'] instanceof DateTimeImmutable;
                }),
            )
            ->willReturn(null);

        $listener = new InvoiceAccountingListener($posting, $this->invoiceRepository($invoice), new NullLogger());
        $listener(new BusinessEvent(InvoiceEvent::CREATED, ['invoiceId' => 5, 'amount' => 120_00]));
    }

    public function testPaymentRegisteredUsesPaymentIdAsSource(): void
    {
        $invoice = $this->invoice();
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->once())
            ->method('postForEvent')
            ->with(
                AccountingEventType::InvoicePaymentRegistered,
                'invoice_payment',
                77,
                $this->callback(static function (array $context): bool {
                    return $context['amount'] === 50_00
                        && $context['currency'] === 'RUB'
                        && $context['entryDate']->format('Y-m-d') === '2026-11-10';
                }),
            )
            ->willReturn(null);

        $listener = new InvoiceAccountingListener($posting, $this->invoiceRepository($invoice), new NullLogger());
        $listener(new BusinessEvent(InvoiceEvent::PAYMENT_REGISTERED, [
            'invoiceId' => 5,
            'dealId' => 9,
            'paymentId' => 77,
            'amount' => 50_00,
            'paidAmount' => 50_00,
            'outstanding' => 70_00,
            'fullyPaid' => false,
            'paidAt' => '2026-11-10',
        ]));
    }

    public function testListenerSwallowsPostingErrors(): void
    {
        $invoice = $this->invoice();
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->method('postForEvent')->willThrowException(new \RuntimeException('database down'));

        $listener = new InvoiceAccountingListener($posting, $this->invoiceRepository($invoice), new NullLogger());

        $listener(new BusinessEvent(InvoiceEvent::CREATED, ['invoiceId' => 5]));

        $this->assertTrue(true);
    }

    public function testUnknownEventIsIgnored(): void
    {
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->never())->method('postForEvent');

        $listener = new InvoiceAccountingListener(
            $posting,
            $this->createMock(InvoiceRepositoryInterface::class),
            new NullLogger(),
        );
        $listener(new BusinessEvent('invoice.overdue', ['invoiceId' => 5]));
    }

    private function invoice(): Invoice
    {
        return new Invoice(
            'СЧ-2026-0001',
            3,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-11-01'),
            120_00,
            dealId: 9,
        );
    }

    private function invoiceRepository(Invoice $invoice): InvoiceRepositoryInterface
    {
        $service = $this->createMock(InvoiceRepositoryInterface::class);
        $service->method('findById')->willReturn($invoice);

        return $service;
    }
}
