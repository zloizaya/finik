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

namespace App\Module\Bot\Application\Service;

use App\Module\Bot\Domain\Exception\BotCategoryNotFoundException;
use App\Module\Bot\Domain\Exception\BotProjectNotFoundException;
use App\Module\Bot\Domain\Exception\BotWalletNotFoundException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use App\Module\Bot\Domain\ValueObject\ParsedCommand;
use App\Module\Categorization\Application\Service\CategorizationServiceInterface;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\MoneyFormatter;
use DateTimeImmutable;
use DateTimeZone;

use function mb_stripos;
use function trim;

/**
 * Создание операций и чтение данных по командам бота.
 *
 * Работает через доменные контракты других модулей (транзакции, кошельки,
 * категории, проекты, категоризация) — прямых зависимостей на классы
 * модулей нет.
 */
final readonly class BotOperationExecutor implements BotOperationExecutorInterface
{
    public const MAX_LAST_TRANSACTIONS = 20;

    /** Копейки → «1 234,56 ₽» (общий формат проекта). */
    private static function format(int $minorUnits, string $currency): string
    {
        return MoneyFormatter::format($minorUnits, $currency);
    }

    public function __construct(
        private TransactionServiceInterface $transactionService,
        private TransactionRepositoryInterface $transactionRepository,
        private WalletRepositoryInterface $walletRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private ProjectRepositoryInterface $projectRepository,
        private BotSettingsServiceInterface $settings,
        private CategorizationServiceInterface $categorizationService,
    ) {
    }

    public function createTransaction(ParsedCommand $command): Transaction
    {
        $amount = $command->amount ?? 0;
        $type = $command->transactionType === 'income' ? Transaction::TYPE_INCOME : Transaction::TYPE_EXPENSE;

        $walletId = $this->resolveWallet($command->walletName);
        $date = $this->resolveDate($command->date);
        $categoryId = $this->resolveCategoryId($command->categoryName, $type);
        $projectId = $this->resolveProjectId($command->projectName);

        $transaction = $type === Transaction::TYPE_INCOME
            ? $this->transactionService->createIncome(
                walletId: $walletId,
                amount: $amount,
                date: $date,
                categoryId: $categoryId,
                description: $command->description,
                projectId: $projectId,
            )
            : $this->transactionService->createExpense(
                walletId: $walletId,
                amount: $amount,
                date: $date,
                categoryId: $categoryId,
                description: $command->description,
                projectId: $projectId,
            );

        // Явная категория из сообщения (/категория …) приоритетнее правил
        // автокатегоризации; `apply()` сам пропускает транзакцию с категорией.
        if ($categoryId === null) {
            $this->categorizationService->apply($transaction);
        }

        return $transaction;
    }

    public function describeTransaction(Transaction $transaction): string
    {
        $wallet = $this->walletRepository->findById($transaction->getWalletId());
        $amount = $this->format($transaction->getAmount(), $wallet?->getCurrency() ?? "RUB");

        $sign = $transaction->getType() === Transaction::TYPE_INCOME ? '+' : '−';

        $parts = [];
        $parts[] = $transaction->getDescription() ?? ($transaction->getType() === Transaction::TYPE_INCOME ? 'Доход' : 'Расход');

        $categoryId = $transaction->getCategoryId();
        $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);
        $details = $sign . $amount . ', кошелёк «' . ($wallet?->getName() ?? 'неизвестный') . '»';
        $details .= $category === null ? ', без категории' : ', категория «' . $category->getName() . '»';
        $parts[] = $details;

        $project = $this->projectByTransaction($transaction);
        if ($project !== null) {
            $parts[] = 'проект «' . $project->getName() . '»';
        }

        return implode("\n", $parts) . '.';
    }

    public function balance(int $walletId): string
    {
        $wallet = $this->walletRepository->findById($walletId);
        if ($wallet === null) {
            throw BotWalletNotFoundException::forName((string) $walletId);
        }

        $balance = $this->transactionRepository->sumSignedByWallet($walletId);

        return sprintf(
            'Кошелёк «%s»: %s.',
            $wallet->getName(),
            $this->format($balance, $wallet->getCurrency()),
        );
    }

    public function resolveWallet(?string $walletName): int
    {
        if ($walletName === null || trim($walletName) === '') {
            return $this->defaultWalletId();
        }

        $needle = trim($walletName);
        foreach ($this->walletRepository->findAll() as $wallet) {
            if (mb_stripos($wallet->getName(), $needle) !== false) {
                $walletId = $wallet->getId();
                if ($walletId !== null) {
                    return $walletId;
                }
            }
        }

        throw BotWalletNotFoundException::forName($needle);
    }

    /**
     * @return list<Transaction>
     */
    public function lastTransactions(int $count, ?string $walletName = null): array
    {
        $limit = max(1, min($count, self::MAX_LAST_TRANSACTIONS));
        $walletId = $this->resolveWallet($walletName);

        $result = $this->transactionRepository->findPage(new PaginationParams(1, $limit), $walletId);

        return $result->getItems();
    }

    /**
     * @param list<Transaction> $transactions
     */
    public function describeTransactions(array $transactions): string
    {
        if ($transactions === []) {
            return 'Операций не найдено.';
        }

        $lines = [];
        foreach ($transactions as $transaction) {
            $wallet = $this->walletRepository->findById($transaction->getWalletId());
            $amount = $this->format($transaction->getAmount(), $wallet?->getCurrency() ?? 'RUB');
            $sign = $transaction->getType() === Transaction::TYPE_INCOME ? '+' : '−';
            $categoryId = $transaction->getCategoryId();
            $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);
            $lines[] = sprintf(
                '%s %s%s — %s',
                $transaction->getDate()->format('d.m.Y'),
                $sign,
                $amount,
                $category?->getName() ?? ($transaction->getDescription() ?? 'без категории'),
            );
        }

        return implode("\n", $lines);
    }

    public function describeWallets(): string
    {
        $lines = [];
        foreach ($this->walletRepository->findAll() as $wallet) {
            $walletId = $wallet->getId();
            if ($walletId === null) {
                continue;
            }

            $balance = $this->transactionRepository->sumSignedByWallet($walletId);
            $lines[] = sprintf(
                '%s — %s',
                $wallet->getName(),
                $this->format($balance, $wallet->getCurrency()),
            );
        }

        return $lines === [] ? 'Кошельков пока нет.' : implode("\n", $lines);
    }

    /**
     * Кошелёк по умолчанию: настройка бота, иначе первый активный.
     */
    private function defaultWalletId(): int
    {
        $configured = $this->settings->getDefaultWalletId();
        if ($configured !== null) {
            return $configured;
        }

        foreach ($this->walletRepository->findActive() as $wallet) {
            $walletId = $wallet->getId();
            if ($walletId !== null) {
                return $walletId;
            }
        }

        throw BotWalletNotFoundException::withoutDefault();
    }

    /**
     * Категория из сообщения; категории типа `dividend` не подходят для
     * дохода — тип операции уже приведён к expense.
     */
    private function resolveCategoryId(?string $categoryName, string $transactionType): ?int
    {
        if ($categoryName === null || trim($categoryName) === '') {
            return null;
        }

        $needle = trim($categoryName);

        foreach ($this->categoryRepository->findAll() as $category) {
            if (mb_stripos($category->getName(), $needle) === false) {
                continue;
            }

            $type = $category->getType();
            $matches = $type === $transactionType
                || ($transactionType === Transaction::TYPE_EXPENSE && $type === Category::TYPE_DIVIDEND);

            if ($matches) {
                $categoryId = $category->getId();
                if ($categoryId !== null) {
                    return $categoryId;
                }
            }
        }

        throw BotCategoryNotFoundException::forName($needle, $transactionType);
    }

    private function resolveProjectId(?string $projectName): ?int
    {
        if ($projectName === null || trim($projectName) === '') {
            return null;
        }

        $needle = trim($projectName);

        foreach ($this->projectRepository->findAll() as $project) {
            if ($project->isDeleted()) {
                continue;
            }

            if (mb_stripos($project->getName(), $needle) !== false) {
                $projectId = $project->getId();
                if ($projectId !== null) {
                    return $projectId;
                }
            }
        }

        throw BotProjectNotFoundException::forName($needle);
    }

    private function resolveDate(?string $date): DateTimeImmutable
    {
        if ($date !== null && trim($date) !== '') {
            return new DateTimeImmutable(trim($date) . ' 00:00:00', new DateTimeZone('UTC'));
        }

        return new DateTimeImmutable('today', new DateTimeZone('UTC'));
    }

    private function projectByTransaction(Transaction $transaction): ?Project
    {
        $projectId = $transaction->getProjectId();
        if ($projectId === null) {
            return null;
        }

        return $this->projectRepository->findById($projectId);
    }
}