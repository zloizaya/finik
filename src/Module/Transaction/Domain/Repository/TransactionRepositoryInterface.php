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

namespace App\Module\Transaction\Domain\Repository;

use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface TransactionRepositoryInterface
{
    public function findById(int $id): ?Transaction;

    /**
     * @param list<int> $ids
     * @return list<Transaction>
     */
    public function findByIds(array $ids): array;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * Постраничный срез списка операций. Все фильтры применяются в SQL.
     *
     * @param PaginationParams $params
     * @param int|null $walletId
     * @param string|null $type income|expense
     * @param DateTimeImmutable|null $from
     * @param DateTimeImmutable|null $to
     * @param int|null $projectId
     * @param bool $includeDeleted
     * @param list<int>|null $allowedWalletIds null = без ограничения по кошелькам, [] = ни одного
     * @param int|null $amountFrom минимальная сумма в копейках (включительно)
     * @param int|null $amountTo максимальная сумма в копейках (включительно)
     * @return PaginatedResult<Transaction>
     */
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
    ): PaginatedResult;

    public function findWithDeleted(int $id): ?Transaction;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByWallet(int $walletId, bool $includeDeleted = false): array;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Transaction>
     */
    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array;

    /**
     * @return list<Transaction>
     */
    public function findByCategory(int $categoryId): array;

    /**
     * Транзакции кошелька на дату $asOf (включая саму дату).
     *
     * @return list<Transaction>
     */
    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array;

    /**
     * Расходы за период (тип expense). Если $categoryId === null — по всем категориям.
     *
     * @return list<Transaction>
     */
    public function findExpensesByPeriod(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;

    /**
     * Расходы проекта за период (тип expense, amount > 0).
     *
     * @return list<Transaction>
     */
    public function findExpensesByProject(int $projectId, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Возвращает обе записи перевода (исходящую и входящую) по id группы.
     *
     * @return list<Transaction>
     */
    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array;

    /**
     * Транзакции, связанные с контрагентом из справочника Sber.
     *
     * @return list<Transaction>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Транзакции, привязанные к счёту (через invoice_payments).
     *
     * @return list<Transaction>
     */
    public function findByInvoice(int $invoiceId): array;

    public function save(Transaction $transaction): void;

    public function delete(Transaction $transaction): void;

    public function restore(Transaction $transaction): void;

    /**
     * Агрегат операций за период, сгруппированный по типу/категории/валюте/дню.
     *
     * `$unlinkedOnly = true` (метод начисления P&L) исключает операции,
     * привязанные к счетам через `invoice_payments`: их выручка/расход в
     * accrual-режиме признаются по дате выставления счёта, а не по дате
     * оплаты (привязанная операция не должна попасть в отчёт дважды).
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\TransactionPeriodTotals>
     */
    public function aggregatePeriodTotals(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        bool $unlinkedOnly = false,
        ?int $departmentId = null,
    ): array;

    /**
     * Сумма расходных операций категории заданного типа, свёрнутая по валюте
     * (дашборд собственника: выплаченные дивиденды — категория type=dividend).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<array{currency: string, total: int, count: int}>
     */
    public function aggregateExpenseByCategoryType(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $categoryType,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Знаковый остаток по категориям на дату (включительно).
     * Положительный — доходная категория, отрицательный — расходная/дивиденды.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\CategoryBalanceAggregate>
     */
    public function aggregateCategoryBalanceAsOf(
        DateTimeImmutable $asOf,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Обороты по категориям за период: debit — расходы/дивиденды, credit — доходы.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\CategoryTurnoverAggregate>
     */
    public function aggregateCategoryTurnover(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Операции категории за период для карточки счёта (трансферы исключены).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\AccountCardEntry>
     */
    public function findByCategoryAndPeriod(
        int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Агрегат НДС по операциям со ставкой, сгруппированный по
     * типу/валюте/дню/ставке/контрагенту (разрезы по ставке и контрагенту
     * нужны книге НДС в кассовом методе).
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\TransactionVatTotals>
     */
    public function aggregatePeriodVat(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Поступления и расходы по дням за период (прогноз кассовых разрывов).
     *
     * `inflow` = income + входящие переводы, `outflow` = expense + исходящие
     * переводы; обе суммы положительные (копейки, в валюте кошелька). Строки
     * сгруппированы по (дата, валюта) — каждая группа конвертируется в
     * базовую валюту по курсу на свою дату. Трансферы при суммировании по
     * всем кошелькам одной валюты взаимно компенсируются. Ограничение по
     * кошельку и юрлицам — опционально.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\TransactionInOutTotals>
     */
    public function aggregateInOutByDate(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Среднее/σ расходов по категориям за период (baseline детектора аномалий).
     * Группировка по (категория, валюта): сравнение сумм идёт внутри одной
     * валюты. Опциональные фильтры сужают население выборки.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\ExpenseGroupStats>
     */
    public function aggregateExpenseStatsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Среднее/σ расходов по контрагентам за период (baseline детектора аномалий).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\ExpenseGroupStats>
     */
    public function aggregateExpenseStatsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Число расходов по категориям и дням (частота детектора аномалий):
     * и для baseline, и для анализируемого окна — один метод, разные даты.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\ExpenseDailyCount>
     */
    public function aggregateExpenseDailyCountsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Число расходов по контрагентам и дням (частота детектора аномалий).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\ExpenseDailyCount>
     */
    public function aggregateExpenseDailyCountsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Расходы периода — кандидаты детектора аномалий (плоские строки
     * с именами категории/контрагента, без гидратации сущностей).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\ExpenseCandidateRow>
     */
    public function findExpenseCandidates(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Доходы/расходы периода — кандидаты ретро-разбора НДС (плоские строки
     * с реквизитами контрагента, без гидратации сущностей). Только
     * non-transfer операции без soft-delete, упорядочены по дате/id.
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\VatRetroCandidateRow>
     */
    public function findVatRetroCandidates(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $limit,
    ): array;

    /**
     * Обороты по контрагентам за период (income/expense, только операции с
     * контрагентом): суммы в валюте кошелька, группировка «контрагент × валюта»,
     * убывание оборота, LIMIT 50. Пустой список walletIds = ничего не возвращать.
     *
     * @param list<int>|null $walletIds Допустимые кошельки (null — все)
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\CounterpartyTurnoverRow>
     */
    public function aggregateTurnoverByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $walletIds = null,
    ): array;

    /**
     * Агрегат доходов/расходов по контрагентам за период (рентабельность
     * клиентов): только операции с контрагентом, переводы исключены,
     * GROUP BY «контрагент × день × тип × валюта», стабильный порядок.
     * Дневная гранулярность — для пересчёта по курсу на дату операции
     * и бакетизации в когорты.
     *
     * @param list<int>|null $counterpartyIds   Ограничение контрагентами (null — все; [] — ничего)
     * @param list<int>|null $walletIds         Допустимые кошельки (null — все; [] — ничего)
     * @param list<int>|null $legalEntityFilter Допустимые юрлица (null — все)
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\CounterpartyPeriodAggregate>
     */
    public function aggregateByCounterpartyPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $counterpartyIds = null,
        ?array $walletIds = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Дата первой income-операции каждого контрагента за всё время
     * (назначение когорты клиента). Операции с контрагентом без soft-delete.
     *
     * @param list<int>|null $legalEntityFilter Допустимые юрлица (null — все)
     *
     * @return array<int, string> counterpartyId => Y-m-d
     */
    public function firstIncomeByCounterparty(?array $legalEntityFilter = null): array;

    /** Знаковый итог по кошельку (income/transfer: +amount, expense: −amount). */
    public function sumSignedByWallet(int $walletId): int;

    /** Знаковый итог по кошельку за период. */
    public function sumSignedByWalletInPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to): int;

    /**
     * Знаковые итоги по всем/данному кошелькам на дату включительно.
     * Опциональный projectId ограничивает операции проектом.
     *
     * @return array<int, int> walletId => total
     */
    public function sumSignedByWalletsUpTo(
        ?DateTimeImmutable $asOf,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Знаковые суммы по кошельку/валюте/дню на дату включительно.
     * Опциональный projectId ограничивает операции проектом.
     *
     * @return list<\App\Module\Transaction\Domain\ValueObject\WalletDateTotals>
     */
    public function aggregateSignedByWalletDateUpTo(
        DateTimeImmutable $asOf,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array;

    /**
     * Расходы за период: единый SUM (без загрузки сущностей).
     * Опциональный projectId ограничивает операции проектом.
     */
    public function sumExpensesTotal(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): int;

    /** Сумма операций заданного типа за период. */
    public function sumByTypeInPeriod(
        string $type,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
    ): int;
}