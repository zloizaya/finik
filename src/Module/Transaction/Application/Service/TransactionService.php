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

namespace App\Module\Transaction\Application\Service;

use App\Module\Article\Domain\Entity\Article;
use App\Module\Article\Domain\Repository\ArticleRepositoryInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Exception\TransactionAnalyticsInvalidException;
use App\Module\Transaction\Domain\Exception\TransactionCategoryMismatchException;
use App\Module\Transaction\Domain\Exception\TransactionInvalidTransferCurrencyException;
use App\Module\Transaction\Domain\Exception\TransactionInvalidAmountException;
use App\Module\Transaction\Domain\Exception\TransactionNotFoundException;
use App\Module\Transaction\Domain\Exception\TransactionTransferToSameWalletException;
use App\Module\Transaction\Domain\Exception\TransactionUpdateNotAllowedException;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionAnalytics;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;
use App\Module\Vat\Domain\Service\VatServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Money;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\TransactionEvent;
use App\Shared\Domain\Money\Rounding;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function abs;
use function round;

final class TransactionService implements TransactionServiceInterface
{
    private const ENTITY_TYPE = 'transaction';

    /** Минорных единиц в одной major-единице валюты (копейки в рубле). */
    private const MINOR_UNITS = 100;

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly VatServiceInterface $vatService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly CurrentUserIdHolder $currentUserIdHolder,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function findById(int $id): ?Transaction
    {
        return $this->transactionRepository->findById($id);
    }

    public function findWithDeleted(int $id): ?Transaction
    {
        return $this->transactionRepository->findWithDeleted($id);
    }

    public function findAll(bool $includeDeleted = false): array
    {
        return $this->transactionRepository->findAll($includeDeleted);
    }

    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $projectId = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
        array|null $legalEntityFilter = null,
        ?int $departmentId = null,
        ?int $amountFrom = null,
        ?int $amountTo = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $employeeId = null,
    ): PaginatedResult {
        return $this->transactionRepository->findPage(
            $params,
            $walletId,
            $type,
            $from,
            $to,
            $projectId,
            $includeDeleted,
            $allowedWalletIds,
            $legalEntityFilter,
            $departmentId,
            $amountFrom,
            $amountTo,
            $categoryId,
            $counterpartyId,
            $employeeId,
        );
    }

    public function findByWallet(int $walletId, bool $includeDeleted = false): array
    {
        return $this->transactionRepository->findByWallet($walletId, $includeDeleted);
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array
    {
        return $this->transactionRepository->findByPeriod($from, $to, $includeDeleted);
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array {
        return $this->transactionRepository->findByWalletAndPeriod($walletId, $from, $to, $includeDeleted);
    }

    public function createIncome(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
    ): Transaction {
        return $this->create(
            Transaction::TYPE_INCOME,
            $walletId,
            $amount,
            $date,
            $categoryId,
            $description,
            $vatRate,
            $counterpartyId,
            $vatIncluded,
            $projectId,
            $analytics,
            $departmentId,
            $origin,
        );
    }

    public function createExpense(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
    ): Transaction {
        return $this->create(
            Transaction::TYPE_EXPENSE,
            $walletId,
            $amount,
            $date,
            $categoryId,
            $description,
            $vatRate,
            $counterpartyId,
            $vatIncluded,
            $projectId,
            $analytics,
            $departmentId,
            $origin,
        );
    }

    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description = null,
        ?int $toAmount = null,
        ?int $rate = null,
        ?TransactionOrigin $origin = null,
    ): array {
        $fromWallet = $this->getWallet($fromWalletId);
        $toWallet = $this->getWallet($toWalletId);
        $money = Money::fromKopecks($amount, $fromWallet->getCurrency());
        $origin = $this->resolveOrigin($origin);

        $this->assertPositiveAmount($money);

        if ($fromWalletId === $toWalletId) {
            throw TransactionTransferToSameWalletException::create($fromWalletId);
        }

        $fromCurrency = $fromWallet->getCurrency();
        $toCurrency = $toWallet->getCurrency();
        $isMultiCurrency = $fromCurrency !== $toCurrency;

        if ($isMultiCurrency) {
            if ($toAmount === null || $rate === null) {
                throw TransactionInvalidTransferCurrencyException::missingConversion(
                    $fromCurrency,
                    $toCurrency,
                );
            }
            $this->assertTransferConversion($money->toKopecks(), $toAmount, $rate);
            $incomingAmount = $toAmount;
        } elseif ($toAmount !== null || $rate !== null) {
            throw TransactionInvalidTransferCurrencyException::unexpectedConversion($fromCurrency);
        } else {
            $incomingAmount = $money->toKopecks();
        }

        $outgoing = new Transaction(
            Transaction::TYPE_TRANSFER,
            $money->negate()->toKopecks(),
            $date,
            $fromWalletId,
            null,
            $description,
            null,
            null,
            null,
            $toAmount,
            $isMultiCurrency ? $toCurrency : null,
            $rate,
            $fromWallet->getLegalEntityId(),
            $origin->sourceType,
            $origin->createdByUserId,
            $origin->bankConnectionId,
        );
        $this->transactionRepository->save($outgoing);

        $transferGroupId = $outgoing->getId();
        if ($transferGroupId === null) {
            throw new \RuntimeException('Failed to persist outgoing transfer record.');
        }

        $outgoing->setTransferGroupId($transferGroupId);
        $this->transactionRepository->save($outgoing);

        $incoming = new Transaction(
            Transaction::TYPE_TRANSFER,
            $incomingAmount,
            $date,
            $toWalletId,
            null,
            $description,
            null,
            null,
            null,
            $money->negate()->toKopecks(),
            $isMultiCurrency ? $fromCurrency : null,
            $rate,
            $toWallet->getLegalEntityId(),
            $origin->sourceType,
            $origin->createdByUserId,
            $origin->bankConnectionId,
        );
        $incoming->setTransferGroupId($transferGroupId);
        $this->transactionRepository->save($incoming);

        foreach ([$outgoing, $incoming] as $transfer) {
            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $transfer->getId(),
                AuditAction::Create,
            );
        }

        return [$outgoing, $incoming];
    }

    public function update(
        int $id,
        ?int $amount = null,
        ?DateTimeImmutable $date = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?bool $vatIncluded = null,
        ?int $projectId = null,
        bool $replaceProject = false,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
    ): void {
        $transaction = $this->getTransaction($id);
        $this->assertDepartment($departmentId);
        if ($departmentId !== null) {
            $transaction->changeDepartment($departmentId);
        }

        $this->assertNotTransfer($transaction);
        $before = $this->snapshot($transaction);

        if ($amount !== null) {
            $money = Money::fromKopecks($amount, $this->getWallet($transaction->getWalletId())->getCurrency());
            $this->assertPositiveAmount($money);
            $transaction->setAmount($money->toKopecks());
        }

        if ($date !== null) {
            $transaction->setDate($date);
        }

        if ($description !== null) {
            $transaction->setDescription($description);
        }

        if ($vatRate !== null) {
            $transaction->setVatRate($vatRate);
        }

        if ($replaceProject) {
            if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
                throw ProjectNotFoundException::forId($projectId);
            }

            $transaction->changeProject($projectId);
        }

        if ($analytics !== null) {
            $this->applyAnalytics(
                $transaction,
                $transaction->getType(),
                $transaction->getCategoryId(),
                $analytics,
            );
        }

        $this->recalculateVat(
            $transaction,
            $vatRate ?? $transaction->getVatRate(),
            $vatIncluded ?? $transaction->isVatIncluded(),
        );

        $this->transactionRepository->save($transaction);
        $this->auditUpdateWithDiff($transaction, $before);
    }

    public function changeCategory(int $id, ?int $categoryId): void
    {
        $transaction = $this->getTransaction($id);

        $this->assertNotTransfer($transaction);

        if ($categoryId !== null) {
            $this->getCategoryOfType($transaction->getType(), $categoryId);
        }

        $before = $this->snapshot($transaction);
        $transaction->changeCategory($categoryId);
        $this->transactionRepository->save($transaction);
        $this->auditUpdateWithDiff($transaction, $before);
    }

    public function delete(int $id): void
    {
        $transaction = $this->getTransaction($id);

        $transferGroupId = $transaction->getTransferGroupId();

        if ($transferGroupId !== null) {
            foreach ($this->transactionRepository->findByTransferGroup(
                $transferGroupId,
            ) as $groupTransaction) {
                $this->transactionRepository->delete($groupTransaction);
                $this->auditService->log(
                    self::ENTITY_TYPE,
                    (string) $groupTransaction->getId(),
                    AuditAction::Delete,
                );
                $this->publishDeleted($groupTransaction, transfer: true);
            }

            return;
        }

        $this->transactionRepository->delete($transaction);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->publishDeleted($transaction);
    }

    /**
     * Публикация удаления операции: модуль Invoice на неё подписывается и
     * отвязывает платёж по счёту (счёт с платежами удалить нельзя).
     */
    private function publishDeleted(Transaction $transaction, bool $transfer = false): void
    {
        $id = $transaction->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(
            new BusinessEvent(
                TransactionEvent::DELETED,
                ['transactionId' => $id, 'type' => $transaction->getType(), 'transfer' => $transfer],
                'transaction:' . $id,
            ),
        );
    }

    public function restore(int $id): void
    {
        $transaction = $this->transactionRepository->findWithDeleted($id);

        if ($transaction === null) {
            throw TransactionNotFoundException::forId($id);
        }

        $transferGroupId = $transaction->getTransferGroupId();

        if ($transferGroupId !== null) {
            foreach ($this->transactionRepository->findByTransferGroup($transferGroupId, true) as $groupTransaction) {
                if (!$groupTransaction->isDeleted()) {
                    continue;
                }

                $this->transactionRepository->restore($groupTransaction);
                $this->auditService->log(
                    self::ENTITY_TYPE,
                    (string) $groupTransaction->getId(),
                    AuditAction::Restore,
                );
            }
        } else {
            $this->transactionRepository->restore($transaction);
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
        }
    }

    private function resolveOrigin(?TransactionOrigin $origin): TransactionOrigin
    {
        if ($origin !== null) {
            return $origin;
        }

        $userId = $this->currentUserIdHolder->get();

        return $userId === null
            ? TransactionOrigin::system()
            : TransactionOrigin::user($userId);
    }

    private function create(
        string $type,
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId,
        ?string $description,
        ?int $vatRate,
        ?int $counterpartyId,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
    ): Transaction {
        $wallet = $this->getWallet($walletId);
        $this->assertDepartment($departmentId);
        $money = Money::fromKopecks($amount, $wallet->getCurrency());
        $origin = $this->resolveOrigin($origin);

        $this->assertPositiveAmount($money);
        $category = $categoryId === null ? null : $this->getCategoryOfType($type, $categoryId);

        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }

        $transaction = new Transaction(
            $type,
            $money->toKopecks(),
            $date,
            $walletId,
            $categoryId,
            $description,
            $vatRate,
            $counterpartyId,
            $projectId,
            null,
            null,
            null,
            $wallet->getLegalEntityId(),
            $origin->sourceType,
            $origin->createdByUserId,
            $origin->bankConnectionId,
        );
        $transaction->changeDepartment($departmentId);
        if ($analytics !== null) {
            $this->applyAnalytics($transaction, $type, $categoryId, $analytics);
        }
        $this->recalculateVat($transaction, $vatRate, $vatIncluded);
        $this->transactionRepository->save($transaction);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $transaction->getId(),
            AuditAction::Create,
        );

        $this->publishCreated($transaction);

        return $transaction;
    }

    /**
     * Публикация создания операции: модуль Approval на неё подписывается и
     * заводит заявку на согласование, если сумма превышает порог правила.
     */
    private function publishCreated(Transaction $transaction): void
    {
        $id = $transaction->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(
            new BusinessEvent(
                TransactionEvent::CREATED,
                [
                    'transactionId' => $id,
                    'type' => $transaction->getType(),
                    'amount' => abs($transaction->getAmount()),
                ],
                'transaction:' . $id,
            ),
        );
    }

    private function applyAnalytics(
        Transaction $transaction,
        string $type,
        ?int $categoryId,
        TransactionAnalytics $analytics,
    ): void {
        $articleId = $analytics->articleId;
        if ($articleId !== null) {
            $article = $this->articleRepository->findById($articleId);
            if ($article === null) {
                throw TransactionAnalyticsInvalidException::forField('articleId');
            }
            if ($article->getType() !== $type) {
                throw TransactionAnalyticsInvalidException::forField('articleId');
            }
            $articleCategoryId = $article->getCategoryId();
            if ($articleCategoryId !== null && $articleCategoryId !== $categoryId) {
                throw TransactionAnalyticsInvalidException::categoryMismatch();
            }
        }

        $productId = $analytics->productId;
        if ($productId !== null && $this->productRepository->findById($productId) === null) {
            throw TransactionAnalyticsInvalidException::forField('productId');
        }

        $employeeId = $analytics->employeeId;
        if ($employeeId !== null && $this->employeeRepository->findById($employeeId) === null) {
            throw TransactionAnalyticsInvalidException::forField('employeeId');
        }

        $transaction->assignAnalytics($analytics);
    }

    /**
     * Пересчитывает сумму НДС операции по действующей сумме и ставке.
     * Без ставки НДС сумма не хранится (null), у переводов ставка всегда null.
     */
    private function recalculateVat(Transaction $transaction, ?int $vatRate, bool $vatIncluded): void
    {
        $vatAmount = null;

        if ($vatRate !== null) {
            $vatAmount = $this->vatService
                ->extractVat(abs($transaction->getAmount()), $vatRate, $vatIncluded)
                ->getVat();
        }

        $transaction->setVat($vatIncluded, $vatAmount);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Transaction $transaction): array
    {
        return [
            'type' => $transaction->getType(),
            'amount' => $transaction->getAmount(),
            'date' => $transaction->getDate()->format('Y-m-d'),
            'walletId' => $transaction->getWalletId(),
            'categoryId' => $transaction->getCategoryId(),
            'description' => $transaction->getDescription(),
            'vatRate' => $transaction->getVatRate(),
            'vatIncluded' => $transaction->isVatIncluded(),
            'vatAmount' => $transaction->getVatAmount(),
            'counterpartyId' => $transaction->getCounterpartyId(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Transaction $transaction, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($transaction));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $transaction->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }

    private function getTransaction(int $id): Transaction
    {
        $transaction = $this->transactionRepository->findById($id);

        if ($transaction === null) {
            throw TransactionNotFoundException::forId($id);
        }

        return $transaction;
    }

    /**
     * Проверяет согласованность `toAmount` и `rate`: расхождение допускается
     * в пределах одной минорной единицы валюты получателя (округление).
     */
    private function assertTransferConversion(int $amount, int $toAmount, int $rate): void
    {
        if ($toAmount <= 0) {
            throw TransactionInvalidTransferCurrencyException::invalidToAmount();
        }

        if ($rate <= 0) {
            throw TransactionInvalidTransferCurrencyException::invalidRate();
        }

        $expected = Rounding::halfUp($amount * $rate, self::MINOR_UNITS);
        if (abs($expected - $toAmount) > 1) {
            throw TransactionInvalidTransferCurrencyException::invalidRate();
        }
    }

    private function getWallet(int $id): Wallet
    {
        $wallet = $this->walletRepository->findById($id);

        if ($wallet === null) {
            throw WalletNotFoundException::forId($id);
        }

        return $wallet;
    }

    private function getCategoryOfType(string $transactionType, int $categoryId): Category
    {
        $category = $this->getCategory($categoryId);

        // Дивиденды (этап P4) — расходная категория особого типа: выплата
        // собственнику проводится операцией expense с категорией type=dividend.
        $typeMatches = $category->getType() === $transactionType
            || ($transactionType === 'expense' && $category->getType() === Category::TYPE_DIVIDEND);

        if (!$typeMatches) {
            throw TransactionCategoryMismatchException::create(
                $transactionType,
                $category->getType(),
            );
        }

        return $category;
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    private function assertPositiveAmount(Money $money): void
    {
        if (!$money->isPositive()) {
            throw TransactionInvalidAmountException::create($money->toKopecks());
        }
    }

    private function assertNotTransfer(Transaction $transaction): void
    {
        if ($transaction->getType() === Transaction::TYPE_TRANSFER) {
            throw TransactionUpdateNotAllowedException::create((int) $transaction->getId());
        }
    }
    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}