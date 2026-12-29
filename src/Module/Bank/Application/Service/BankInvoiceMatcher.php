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

namespace App\Module\Bank\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Bank\Domain\Service\BankInvoiceCandidate;
use App\Module\Bank\Domain\Service\BankInvoiceMatchPolicy;
use App\Module\Bank\Domain\Service\BankInvoiceMatchResult;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Enum\InvoicePaymentSource;
use App\Module\Invoice\Domain\Exception\InvoiceAlreadyPaidException;
use App\Module\Invoice\Domain\Exception\InvoiceCannotBeCancelledException;
use App\Module\Invoice\Domain\Exception\InvoiceNotFoundException;
use App\Module\Invoice\Domain\Exception\InvoicePaymentExceedsAmountException;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

use function array_key_exists;
use function str_contains;

/**
 * Автоматическая оплата счёта входящей банковской операцией.
 *
 * Сервис не создаёт новую транзакцию: он передаёт в InvoiceService уже
 * импортированную банковскую операцию (transactionId) и кошелёк подключения.
 * Повторный вызов для той же транзакции идемпотентен: если платёж уже есть
 * (или его успели создать параллельно), повторная регистрация не происходит.
 */
final readonly class BankInvoiceMatcher
{
    private const INVOICE_ENTITY_TYPE = 'invoice';

    /**
     * Для банковских платежей сохраняем source=bank и method=bank: API-ручка
     * ручной оплаты принимает только manual, но доменный сервис и БД допускают
     * строковый способ проведения; bank явно отделяет автоматический платёж.
     */
    private const PAYMENT_METHOD = 'bank';

    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private InvoicePaymentRepositoryInterface $payments,
        private InvoiceServiceInterface $invoiceService,
        private CounterpartyRepositoryInterface $counterparties,
        private WalletRepositoryInterface $wallets,
        private BankInvoiceMatchPolicy $matchPolicy,
        private AuditServiceInterface $auditService,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return BankInvoiceMatchResult|null null — счёт не найден, неоднозначен
     *                                      или платёж уже зарегистрирован
     */
    public function matchAndRegister(
        BankOperationDto $operation,
        int $transactionId,
        int $walletId,
        ?int $operationCounterpartyId = null,
    ): ?BankInvoiceMatchResult {
        // Матчим только поступления: расход не может оплатить счёт поступлением.
        $amount = $operation->getAmount();
        if ($amount <= 0 || $transactionId <= 0) {
            return null;
        }

        if ($this->payments->findByTransaction($transactionId) !== []) {
            $this->logger->info('Bank invoice auto-match skipped: transaction is already linked to a payment.', [
                'operationId' => $operation->getOperationId(),
                'transactionId' => $transactionId,
            ]);

            return null;
        }

        $candidates = $this->loadCandidates();

        $wallet = $this->wallets->findById($walletId);
        $operationCurrency = $this->matchPolicy->normalizeCurrency(
            (string) $operation->getCurrency(),
            $wallet?->getCurrency() ?? 'RUB',
        );

        $candidate = $this->matchPolicy->select(
            $operation->getPaymentPurpose(),
            $amount,
            $operationCurrency,
            $operationCounterpartyId,
            $operation->getPayerInn(),
            $candidates,
        );

        if ($candidate === null) {
            $this->logger->debug('Bank invoice auto-match skipped: no unambiguous eligible invoice.', [
                'operationId' => $operation->getOperationId(),
                'transactionId' => $transactionId,
            ]);

            return null;
        }

        $invoiceId = $candidate->getInvoiceId();

        try {
            $payment = $this->invoiceService->registerPayment(
                $invoiceId,
                $amount,
                $operation->getDate(),
                $walletId,
                $transactionId,
                self::PAYMENT_METHOD,
                InvoicePaymentSource::Bank->value,
            );
        } catch (InvoiceCannotBeCancelledException | InvoiceAlreadyPaidException
            | InvoicePaymentExceedsAmountException | InvoiceNotFoundException $e) {
            // Состояние счёта изменилось между выборкой и оплатой — не ломаем
            // импорт выписки, просто пропускаем автоплатёж.
            $this->logger->warning('Bank invoice auto-match skipped: invoice is no longer payable.', [
                'operationId' => $operation->getOperationId(),
                'transactionId' => $transactionId,
                'invoiceId' => $invoiceId,
                'error' => $e->getMessage(),
            ]);

            return null;
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                $this->logger->info('Bank invoice auto-match skipped: payment already registered for transaction.', [
                    'operationId' => $operation->getOperationId(),
                    'transactionId' => $transactionId,
                    'invoiceId' => $invoiceId,
                ]);

                return null;
            }

            throw $e;
        }

        $paymentId = $payment->getId();
        if ($paymentId === null) {
            throw new RuntimeException('Failed to persist bank invoice payment.');
        }

        $this->auditService->log(
            self::INVOICE_ENTITY_TYPE,
            (string) $invoiceId,
            AuditAction::Update,
            null,
            [
                'event' => 'invoice.bank_payment_matched',
                'paymentId' => $paymentId,
                'invoiceNumber' => $candidate->getNumber(),
                'transactionId' => $transactionId,
                'bankOperationId' => $operation->getOperationId(),
                'source' => InvoicePaymentSource::Bank->value,
                'method' => self::PAYMENT_METHOD,
                'amount' => $amount,
            ],
        );

        return new BankInvoiceMatchResult(
            $invoiceId,
            $paymentId,
            $candidate->getNumber(),
            $amount,
        );
    }

    /**
     * @return list<BankInvoiceCandidate>
     */
    private function loadCandidates(): array
    {
        /** @var array<int, ?string> $innByCounterparty */
        $innByCounterparty = [];
        $candidates = [];

        foreach ($this->invoices->findUnpaid() as $invoice) {
            $invoiceId = $invoice->getId();
            $counterpartyId = $invoice->getCounterpartyId();
            if ($invoiceId === null || $counterpartyId === null) {
                continue;
            }

            if (!array_key_exists($counterpartyId, $innByCounterparty)) {
                $innByCounterparty[$counterpartyId] = $this->counterparties
                    ->findById($counterpartyId)
                    ?->getInn();
            }

            $candidates[] = new BankInvoiceCandidate(
                $invoiceId,
                $invoice->getNumber(),
                $invoice->getStatus(),
                $invoice->getKind(),
                $invoice->getCurrency(),
                $counterpartyId,
                $innByCounterparty[$counterpartyId],
                $invoice->getAmount(),
                $invoice->getPaidAmount(),
            );
        }

        return $candidates;
    }

    private function isUniqueViolation(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $message = $current->getMessage();

            if (str_contains($message, '23505')
                || str_contains($message, 'invoice_payments_index_invoice_transaction')
                || str_contains($message, 'duplicate key value')) {
                return true;
            }
        }

        return false;
    }
}
