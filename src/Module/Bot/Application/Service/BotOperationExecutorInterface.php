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

use App\Module\Bot\Domain\ValueObject\ParsedCommand;
use App\Module\Transaction\Domain\Entity\Transaction;

/**
 * Выполнение операций бота: создание транзакций, чтение баланса и последних
 * операций пользователя.
 *
 * Отдельный контракт (а не методы `BotServiceInterface`): операции требуют
 * справочников модулей Transaction/Wallet/Category/Project, а `BotService`
 * занимается только оркестрацией диалога.
 */
interface BotOperationExecutorInterface
{
    /**
     * Создать операцию из разобранного свободного текста.
     *
     * Категория: явная (`/категория …`) либо подобранная правилами
     * категоризации ({@see \App\Module\Categorization\Application\Service\CategorizationServiceInterface}).
     */
    public function createTransaction(ParsedCommand $command): Transaction;

    /**
     * Текст ответа о созданной операции (сумма, кошелёк, категория).
     */
    public function describeTransaction(Transaction $transaction): string;

    /**
     * Остаток кошелька; $walletName — фильтр по имени («/balance Сбер»),
     * null — кошелёк по умолчанию.
     */
    public function balance(int $walletId): string;

    /** Найти кошелёк по имени (точное совпадение не обязательно). */
    public function resolveWallet(?string $walletName): int;

    /**
     * Последние операции пользователя: $count строк, $walletName — фильтр.
     *
     * @return list<Transaction>
     */
    public function lastTransactions(int $count, ?string $walletName = null): array;

    /**
     * Текст ответа со списком операций.
     *
     * @param list<Transaction> $transactions
     */
    public function describeTransactions(array $transactions): string;

    /** Названия кошельков пользователя для подсказок (с балансами). */
    public function describeWallets(): string;
}