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

namespace App\Module\Report\Application\Service;

use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

final class ReportService implements ReportServiceInterface
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
    ) {
    }

    public function incomeStatement(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $income = 0;
        $expense = 0;
        $incomeByCategory = [];
        $expenseByCategory = [];

        foreach ($transactions as $transaction) {
            $amount = $transaction->getAmount();

            if ($transaction->getType() === Transaction::TYPE_INCOME) {
                $income += $amount;
                $this->addToCategoryTotals($incomeByCategory, $transaction, $amount);
            } elseif ($transaction->getType() === Transaction::TYPE_EXPENSE) {
                $expense += $amount;
                $this->addToCategoryTotals($expenseByCategory, $transaction, $amount);
            }
        }

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'income' => $income,
            'expense' => $expense,
            'profit' => $income - $expense,
            'incomeByCategory' => array_values($incomeByCategory),
            'expenseByCategory' => array_values($expenseByCategory),
        ];
    }

    public function cashFlow(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $operating = 0;

        foreach ($transactions as $transaction) {
            if ($transaction->getType() === Transaction::TYPE_INCOME) {
                $operating += $transaction->getAmount();
            } elseif ($transaction->getType() === Transaction::TYPE_EXPENSE) {
                $operating -= $transaction->getAmount();
            }
        }

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'operating' => $operating,
            'investing' => 0,
            'financing' => 0,
            'netChange' => $operating,
        ];
    }

    public function balanceSheet(DateTimeImmutable $asOf): array
    {
        $wallets = $this->walletRepository->findAll();

        $assets = 0;
        $walletData = [];

        foreach ($wallets as $wallet) {
            $balance = $this->walletBalanceAsOf($wallet, $asOf);
            $assets += $balance;
            $walletData[] = [
                'id' => $wallet->getId() ?? 0,
                'name' => $wallet->getName(),
                'currency' => $wallet->getCurrency(),
                'balance' => $balance,
            ];
        }

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'assets' => $assets,
            'liabilities' => 0,
            'equity' => $assets,
            'wallets' => $walletData,
        ];
    }

    private function walletBalanceAsOf(Wallet $wallet, DateTimeImmutable $asOf): int
    {
        $balance = 0;

        foreach ($this->transactionRepository->findByWalletUpTo($wallet->getId() ?? 0, $asOf) as $transaction) {
            $balance += match ($transaction->getType()) {
                Transaction::TYPE_INCOME, Transaction::TYPE_TRANSFER => $transaction->getAmount(),
                Transaction::TYPE_EXPENSE => -1 * $transaction->getAmount(),
                default => 0,
            };
        }

        return $balance;
    }

    /**
     * @param array<int, array{categoryId: int|null, categoryName: string, amount: int}> $totals
     */
    private function addToCategoryTotals(
        array &$totals,
        Transaction $transaction,
        int $amount,
    ): void {
        $category = $transaction->getCategory();
        $key = $category?->getId() ?? 0;

        if (!isset($totals[$key])) {
            $totals[$key] = [
                'categoryId' => $category?->getId(),
                'categoryName' => $category?->getName() ?? 'Без категории',
                'amount' => 0,
            ];
        }

        $totals[$key]['amount'] += $amount;
    }
}