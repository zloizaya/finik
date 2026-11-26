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

namespace App\Module\Deal\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Enum\BankProviderCode;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Service\DealPaymentServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\ValueObject\DealPaymentItem;
use App\Module\Deal\Domain\ValueObject\DealPaymentSummary;
use App\Module\Deal\Domain\ValueObject\DealPaymentsResult;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Module\Invoice\Domain\Enum\InvoicePaymentStatus;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;

use function array_filter;
use function array_keys;
use function count;
use function implode;
use function max;
use function min;
use function round;
use function sort;
use function trim;
use function usort;

/** Лента платежей по сделке и итоги оплаты. */
final readonly class DealPaymentService implements DealPaymentServiceInterface
{
    public function __construct(
        private DealServiceInterface $deals,
        private InvoiceRepositoryInterface $invoices,
        private InvoicePaymentRepositoryInterface $payments,
        private TransactionRepositoryInterface $transactions,
        private CurrencyServiceInterface $currency,
        private UserRepositoryInterface $users,
        private BankConnectionRepositoryInterface $banks,
    ) {
    }

    public function getPayments(int $dealId): DealPaymentsResult
    {
        $deal = $this->deals->findById($dealId);
        $dealCurrency = $deal->getCurrency();

        /** @var array<int, Invoice> $invoiceById */
        $invoiceById = [];
        foreach ($this->invoices->findByDealId($dealId) as $invoice) {
            $invoiceId = $invoice->getId();
            if ($invoiceId !== null) {
                $invoiceById[$invoiceId] = $invoice;
            }
        }

        /** @var list<int> $invoiceIds */
        $invoiceIds = array_keys($invoiceById);
        $payments = $this->payments->findByInvoiceIds($invoiceIds);

        /** @var array<int, true> $transactionIdMap */
        $transactionIdMap = [];
        foreach ($payments as $payment) {
            $transactionIdMap[$payment->getTransactionId()] = true;
        }

        /** @var list<int> $transactionIds */
        $transactionIds = array_keys($transactionIdMap);
        $transactions = $this->transactions->findByIds($transactionIds);

        /** @var array<int, Transaction> $transactionById */
        $transactionById = [];
        foreach ($transactions as $transaction) {
            $transactionId = $transaction->getId();
            if ($transactionId !== null) {
                $transactionById[$transactionId] = $transaction;
            }
        }

        /** @var array<int, User> $userById */
        $userById = [];
        /** @var array<int, BankConnection> $bankById */
        $bankById = [];
        foreach ($transactions as $transaction) {
            $sourceType = $transaction->getSourceType();
            $userId = $transaction->getCreatedByUserId();
            if ($sourceType === TransactionOrigin::TYPE_USER && $userId !== null && !isset($userById[$userId])) {
                $user = $this->users->findById($userId);
                if ($user !== null) {
                    $userById[$userId] = $user;
                }
            }

            $bankId = $transaction->getBankConnectionId();
            if ($sourceType === TransactionOrigin::TYPE_BANK && $bankId !== null && !isset($bankById[$bankId])) {
                $bank = $this->banks->findById($bankId);
                if ($bank !== null) {
                    $bankById[$bankId] = $bank;
                }
            }
        }

        /** @var list<DealPaymentItem> $items */
        $items = [];
        $paid = 0;
        /** @var array<string, true> $missingRateMap */
        $missingRateMap = [];

        foreach ($payments as $payment) {
            $invoice = $invoiceById[$payment->getInvoiceId()] ?? null;
            if ($invoice === null) {
                continue;
            }

            $transaction = $transactionById[$payment->getTransactionId()] ?? null;
            [$createdByName, $createdByType] = $this->resolveAuthor($transaction, $userById, $bankById);
            $currency = $invoice->getCurrency();

            $items[] = new DealPaymentItem(
                id: (int) $payment->getId(),
                paidAt: $payment->getPaidAt(),
                amount: $payment->getAmount(),
                currency: $currency,
                source: $payment->getSource(),
                method: $payment->getMethod(),
                status: $payment->getStatus(),
                invoiceId: $payment->getInvoiceId(),
                invoiceNumber: $invoice->getNumber(),
                transactionId: $payment->getTransactionId(),
                createdByName: $createdByName,
                createdByType: $createdByType,
            );

            if ($payment->getStatus() !== InvoicePaymentStatus::Completed->value) {
                continue;
            }

            if ($currency === $dealCurrency) {
                $paid += $payment->getAmount();
                continue;
            }

            try {
                $paid += $this->currency->convert(
                    $payment->getAmount(),
                    $currency,
                    $dealCurrency,
                    $payment->getPaidAt(),
                );
            } catch (CurrencyRateNotAvailableException) {
                $missingRateMap[$currency] = true;
            }
        }

        usort(
            $items,
            static fn(DealPaymentItem $left, DealPaymentItem $right): int =>
                $right->paidAt <=> $left->paidAt ?: $right->id <=> $left->id,
        );

        $missingRates = array_keys($missingRateMap);
        sort($missingRates);

        $total = $deal->getAmount();
        $paidValue = $missingRates === [] ? $paid : null;
        $remaining = $paidValue === null ? null : max(0, $total - $paidValue);
        $overpaid = $paidValue === null ? 0 : max(0, $paidValue - $total);
        $progressPercent = $paidValue === null
            ? null
            : ($total > 0 ? round(min(100, $paidValue / $total * 100), 1) : 0.0);

        return new DealPaymentsResult(
            items: $items,
            summary: new DealPaymentSummary(
                currency: $dealCurrency,
                total: $total,
                paid: $paidValue,
                remaining: $remaining,
                overpaid: $overpaid,
                progressPercent: $progressPercent,
                paymentsCount: count($items),
                missingRates: $missingRates,
            ),
        );
    }

    /**
     * @param array<int, User> $userById
     * @param array<int, BankConnection> $bankById
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveAuthor(
        ?Transaction $transaction,
        array $userById,
        array $bankById,
    ): array {
        if ($transaction === null) {
            return [null, null];
        }

        $sourceType = $transaction->getSourceType();
        if ($sourceType === TransactionOrigin::TYPE_BANK) {
            $bankId = $transaction->getBankConnectionId();
            $bank = $bankId !== null ? ($bankById[$bankId] ?? null) : null;
            if ($bank === null) {
                return ['Банк', TransactionOrigin::TYPE_BANK];
            }

            $displayName = trim((string) $bank->getDisplayName());
            if ($displayName !== '') {
                return [$displayName, TransactionOrigin::TYPE_BANK];
            }

            $provider = BankProviderCode::tryFrom($bank->getProviderCode());

            return [$provider?->label() ?? 'Банк', TransactionOrigin::TYPE_BANK];
        }

        if ($sourceType === TransactionOrigin::TYPE_USER) {
            $userId = $transaction->getCreatedByUserId();
            if ($userId === null) {
                return ['Пользователь', TransactionOrigin::TYPE_USER];
            }

            $user = $userById[$userId] ?? null;
            if ($user === null) {
                return ['Пользователь #' . $userId, TransactionOrigin::TYPE_USER];
            }

            $name = trim(implode(' ', array_filter(
                [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
                static fn(?string $part): bool => $part !== null && trim($part) !== '',
            )));

            return [$name !== '' ? $name : $user->getEmail(), TransactionOrigin::TYPE_USER];
        }

        if ($sourceType === TransactionOrigin::TYPE_SYSTEM) {
            return ['Система', TransactionOrigin::TYPE_SYSTEM];
        }

        return [null, $sourceType];
    }
}
