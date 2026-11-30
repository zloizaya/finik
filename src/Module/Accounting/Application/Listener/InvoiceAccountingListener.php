<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Listener;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Автоматические проводки по счетам.
 *
 * `invoice.created` → по правилу (по умолчанию Дт 62.01 / Кт 90.01);
 * `invoice.payment_registered` → по правилу (по умолчанию Дт 51 / Кт 62.01).
 * Событие оплаты несёт `paymentId`, поэтому идемпотентность платежей идёт по
 * `('invoice_payment', paymentId, 'invoice.payment_registered')` — частичные
 * оплаты не схлопываются в одну.
 *
 * Правило может быть выключено — тогда `postForEvent()` вернёт `null`.
 * Исключения не пробрасываются: платёж уже зафиксирован, а сбой проводки
 * не должен ломать ответ API (ошибка попадает в лог; закрытый период
 * сохраняется как `failed`-проводка).
 */
#[\App\Shared\Module\RequiresModule('accounting')]
final class InvoiceAccountingListener
{
    public function __construct(
        private readonly PostingServiceInterface $postingService,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(BusinessEvent $event): void
    {
        try {
            if ($event->getName() === InvoiceEvent::CREATED) {
                $this->handleCreated($event);

                return;
            }
            if ($event->getName() === InvoiceEvent::PAYMENT_REGISTERED) {
                $this->handlePayment($event);
            }
        } catch (Throwable $exception) {
            $this->logger->error('Failed to create accounting entry for invoice event.', [
                'event' => $event->getName(),
                'context' => $event->getContext(),
                'exception' => $exception,
            ]);
        }
    }

    private function handleCreated(BusinessEvent $event): void
    {
        $invoiceId = $event->getInt('invoiceId');
        if ($invoiceId === null) {
            return;
        }

        $invoice = $this->invoices->findById($invoiceId);
        if ($invoice === null) {
            return;
        }

        $this->postingService->postForEvent(
            AccountingEventType::InvoiceCreated,
            'invoice',
            $invoiceId,
            [
                'amount' => $invoice->getAmount(),
                'currency' => $invoice->getCurrency(),
                'description' => $this->invoiceDescription($invoice),
                'entryDate' => $invoice->getIssuedAt(),
                'dealId' => $invoice->getDealId(),
                'counterpartyId' => $invoice->getCounterpartyId(),
            ],
        );
    }

    private function handlePayment(BusinessEvent $event): void
    {
        $invoiceId = $event->getInt('invoiceId');
        $paymentId = $event->getInt('paymentId');
        $amount = $event->getInt('amount');
        if ($invoiceId === null || $paymentId === null || $amount === null) {
            return;
        }

        $invoice = $this->invoices->findById($invoiceId);
        if ($invoice === null) {
            return;
        }

        $paidAt = $this->parseDate($event->getString('paidAt') ?? $invoice->getIssuedAt()->format('Y-m-d'));

        $this->postingService->postForEvent(
            AccountingEventType::InvoicePaymentRegistered,
            'invoice_payment',
            $paymentId,
            [
                'amount' => $amount,
                'currency' => $invoice->getCurrency(),
                'description' => 'Оплата счёта ' . $invoice->getNumber(),
                'entryDate' => $paidAt,
                'dealId' => $event->getInt('dealId') ?? $invoice->getDealId(),
                'counterpartyId' => $invoice->getCounterpartyId(),
            ],
        );
    }

    private function invoiceDescription(Invoice $invoice): string
    {
        return 'Счёт ' . $invoice->getNumber() . ' от ' . $invoice->getIssuedAt()->format('d.m.Y');
    }

    private function parseDate(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed === false ? new DateTimeImmutable('today') : $parsed;
    }
}
