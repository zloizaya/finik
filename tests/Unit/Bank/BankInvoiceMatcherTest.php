<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Unit\Bank;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Bank\Application\Service\BankInvoiceMatcher;
use App\Module\Bank\Domain\Service\BankInvoiceMatchPolicy;
use App\Module\Bank\Domain\Service\BankInvoiceMatchResult;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\InvoiceNumberMatcher;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Exception\InvoicePaymentExceedsAmountException;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;

final class BankInvoiceMatcherTest extends Unit
{
    public function testRegistersPaymentForExistingBankTransactionAndAuditsBankSource(): void
    {
        $invoice = $this->invoice();
        $payment = $this->createMock(InvoicePayment::class);
        $payment->method('getId')->willReturn(88);

        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoices->expects($this->once())->method('findUnpaid')->willReturn([$invoice]);

        $payments = $this->createMock(InvoicePaymentRepositoryInterface::class);
        $payments->expects($this->once())->method('findByTransaction')->with(77)->willReturn([]);

        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findById')->with(10)->willReturn(
            new Counterparty(null, 'ООО Ромашка', '7700000001'),
        );

        $wallets = $this->createMock(WalletRepositoryInterface::class);
        $wallets->method('findById')->with(3)->willReturn(new Wallet('Кошелёк', 'RUB'));

        $invoiceService = $this->createMock(InvoiceServiceInterface::class);
        $invoiceService->expects($this->once())
            ->method('registerPayment')
            ->with(
                5,
                100_000,
                $this->callback(
                    static fn (mixed $date): bool => $date instanceof DateTimeImmutable
                        && $date->format('Y-m-d') === '2026-09-01',
                ),
                3,
                77,
                'bank',
                'bank',
            )
            ->willReturn($payment);

        $audit = $this->createMock(AuditServiceInterface::class);
        $audit->expects($this->once())
            ->method('log')
            ->with(
                'invoice',
                '5',
                AuditAction::Update,
                null,
                $this->callback(static function (array $changes): bool {
                    return $changes['event'] === 'invoice.bank_payment_matched'
                        && $changes['paymentId'] === 88
                        && $changes['transactionId'] === 77
                        && $changes['bankOperationId'] === 'op-1'
                        && $changes['source'] === 'bank'
                        && $changes['method'] === 'bank'
                        && $changes['amount'] === 100_000;
                }),
            );

        $matcher = $this->matcher($invoices, $payments, $invoiceService, $counterparties, $wallets, $audit);

        $result = $matcher->matchAndRegister($this->operation(), 77, 3, 10);

        $this->assertInstanceOf(BankInvoiceMatchResult::class, $result);
        $this->assertSame(5, $result->getInvoiceId());
        $this->assertSame(88, $result->getPaymentId());
        $this->assertSame('СЧ-123', $result->getInvoiceNumber());
        $this->assertSame(100_000, $result->getAmount());
    }

    public function testSkipsWhenTransactionAlreadyHasPayment(): void
    {
        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoices->expects($this->never())->method('findUnpaid');

        $payments = $this->createMock(InvoicePaymentRepositoryInterface::class);
        $payments->expects($this->once())
            ->method('findByTransaction')
            ->with(77)
            ->willReturn([$this->createMock(InvoicePayment::class)]);

        $invoiceService = $this->createMock(InvoiceServiceInterface::class);
        $invoiceService->expects($this->never())->method('registerPayment');

        $audit = $this->createMock(AuditServiceInterface::class);
        $audit->expects($this->never())->method('log');

        $matcher = $this->matcher(
            $invoices,
            $payments,
            $invoiceService,
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(WalletRepositoryInterface::class),
            $audit,
        );

        $this->assertNull($matcher->matchAndRegister($this->operation(), 77, 3, 10));
    }

    public function testSkipsWhenRegisterPaymentThrowsDomainException(): void
    {
        $invoiceService = $this->createMock(InvoiceServiceInterface::class);
        $invoiceService->expects($this->once())
            ->method('registerPayment')
            ->willThrowException(InvoicePaymentExceedsAmountException::create());

        $audit = $this->createMock(AuditServiceInterface::class);
        $audit->expects($this->never())->method('log');

        $matcher = $this->matcher(
            $this->invoiceRepositoryWith($this->invoice()),
            $this->emptyPaymentRepository(),
            $invoiceService,
            $this->counterpartyRepository(),
            $this->walletRepository(),
            $audit,
        );

        $this->assertNull($matcher->matchAndRegister($this->operation(), 77, 3, 10));
    }

    public function testTreatsUniquePaymentViolationAsIdempotentSkip(): void
    {
        $invoiceService = $this->createMock(InvoiceServiceInterface::class);
        $invoiceService->expects($this->once())
            ->method('registerPayment')
            ->willThrowException(new RuntimeException(
                'SQLSTATE[23505]: Unique violation: duplicate key value violates unique constraint '
                . '"invoice_payments_index_invoice_transaction"',
            ));

        $audit = $this->createMock(AuditServiceInterface::class);
        $audit->expects($this->never())->method('log');

        $matcher = $this->matcher(
            $this->invoiceRepositoryWith($this->invoice()),
            $this->emptyPaymentRepository(),
            $invoiceService,
            $this->counterpartyRepository(),
            $this->walletRepository(),
            $audit,
        );

        $this->assertNull($matcher->matchAndRegister($this->operation(), 77, 3, 10));
    }

    public function testRethrowsUnexpectedRegistrationFailure(): void
    {
        $invoiceService = $this->createMock(InvoiceServiceInterface::class);
        $invoiceService->expects($this->once())
            ->method('registerPayment')
            ->willThrowException(new RuntimeException('database connection lost'));

        $matcher = $this->matcher(
            $this->invoiceRepositoryWith($this->invoice()),
            $this->emptyPaymentRepository(),
            $invoiceService,
            $this->counterpartyRepository(),
            $this->walletRepository(),
            $this->createMock(AuditServiceInterface::class),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database connection lost');

        $matcher->matchAndRegister($this->operation(), 77, 3, 10);
    }

    public function testDoesNotMatchOutgoingOperation(): void
    {
        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoices->expects($this->never())->method('findUnpaid');

        $payments = $this->createMock(InvoicePaymentRepositoryInterface::class);
        $payments->expects($this->never())->method('findByTransaction');

        $matcher = $this->matcher(
            $invoices,
            $payments,
            $this->createMock(InvoiceServiceInterface::class),
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(WalletRepositoryInterface::class),
            $this->createMock(AuditServiceInterface::class),
        );

        $operation = new BankOperationDto(
            'op-out',
            new DateTimeImmutable('2026-09-01'),
            -100_000,
            paymentPurpose: 'Оплата по счету №СЧ-123',
            currency: 'RUB',
        );

        $this->assertNull($matcher->matchAndRegister($operation, 77, 3, 10));
    }

    private function matcher(
        InvoiceRepositoryInterface $invoices,
        InvoicePaymentRepositoryInterface $payments,
        InvoiceServiceInterface $invoiceService,
        CounterpartyRepositoryInterface $counterparties,
        WalletRepositoryInterface $wallets,
        AuditServiceInterface $audit,
    ): BankInvoiceMatcher {
        return new BankInvoiceMatcher(
            $invoices,
            $payments,
            $invoiceService,
            $counterparties,
            $wallets,
            new BankInvoiceMatchPolicy(new InvoiceNumberMatcher()),
            $audit,
            new NullLogger(),
        );
    }

    private function operation(): BankOperationDto
    {
        return new BankOperationDto(
            'op-1',
            new DateTimeImmutable('2026-09-01'),
            100_000,
            payerName: 'ООО Ромашка',
            paymentPurpose: 'Оплата по счету №СЧ-123 от 01.09.2026',
            payerInn: '7700000001',
            currency: 'RUB',
        );
    }

    private function invoice(): Invoice
    {
        $invoice = new Invoice(
            'СЧ-123',
            10,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-09-01'),
            100_000,
        );
        $invoice->send();

        $property = new ReflectionProperty(Invoice::class, 'id');
        $property->setValue($invoice, 5);

        return $invoice;
    }

    private function invoiceRepositoryWith(Invoice $invoice): InvoiceRepositoryInterface
    {
        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoices->method('findUnpaid')->willReturn([$invoice]);

        return $invoices;
    }

    private function emptyPaymentRepository(): InvoicePaymentRepositoryInterface
    {
        $payments = $this->createMock(InvoicePaymentRepositoryInterface::class);
        $payments->method('findByTransaction')->willReturn([]);

        return $payments;
    }

    private function counterpartyRepository(): CounterpartyRepositoryInterface
    {
        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findById')->with(10)->willReturn(
            new Counterparty(null, 'ООО Ромашка', '7700000001'),
        );

        return $counterparties;
    }

    private function walletRepository(): WalletRepositoryInterface
    {
        $wallets = $this->createMock(WalletRepositoryInterface::class);
        $wallets->method('findById')->with(3)->willReturn(new Wallet('Кошелёк', 'RUB'));

        return $wallets;
    }
}
