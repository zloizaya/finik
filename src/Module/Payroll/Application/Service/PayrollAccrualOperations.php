<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Service;

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Payroll\Domain\Exception\PayrollCurrencyMismatchException;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Общие операции выплаты для отпускных/пособий/расчёта при увольнении.
 */
final readonly class PayrollAccrualOperations
{
    public function __construct(
        private WalletRepositoryInterface $wallets,
        private CategoryRepositoryInterface $categories,
        private TransactionServiceInterface $transactions,
    ) {
    }

    public function resolveWallet(int $walletId, string $currency): Wallet
    {
        $wallet = $this->wallets->findById($walletId);
        if ($wallet === null) {
            throw WalletNotFoundException::forId($walletId);
        }
        if ($wallet->getCurrency() !== $currency) {
            throw PayrollCurrencyMismatchException::create();
        }

        return $wallet;
    }

    /**
     * @return array{date: DateTimeImmutable, transactionId: int}
     */
    public function createExpense(
        int $walletId,
        int $amountKopecks,
        string $currency,
        ?DateTimeImmutable $date,
        ?int $categoryId,
        string $description,
    ): array {
        $this->resolveWallet($walletId, $currency);
        if ($amountKopecks <= 0) {
            throw new InvalidArgumentException('Payout amount must be positive.');
        }
        $category = null;
        if ($categoryId !== null) {
            $category = $this->categories->findById($categoryId);
            if (!$category instanceof Category) {
                throw CategoryNotFoundException::forId($categoryId);
            }
            if ($category->getType() !== 'expense') {
                throw new InvalidArgumentException('Payout category must be of type expense.');
            }
        }
        $payoutDate = ($date ?? new DateTimeImmutable('today', new DateTimeZone('UTC')))->setTime(0, 0, 0);
        $transaction = $this->transactions->createExpense(
            $walletId,
            $amountKopecks,
            $payoutDate,
            $category?->getId(),
            $description,
        );
        $transactionId = $transaction->getId();
        if ($transactionId === null) {
            throw new InvalidArgumentException('Failed to create payout transaction.');
        }

        return ['date' => $payoutDate, 'transactionId' => $transactionId];
    }
}
