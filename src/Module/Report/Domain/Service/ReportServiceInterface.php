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

namespace App\Module\Report\Domain\Service;

use DateTimeImmutable;

interface ReportServiceInterface
{
    /**
     * Управленческий отчёт о прибылях и убытках (P&L) за период.
     * Переводы между кошельками в расчёте не участвуют.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     income: int,
     *     expense: int,
     *     profit: int,
     *     incomeByCategory: list<array{categoryId: int|null, categoryName: string, amount: int}>,
     *     expenseByCategory: list<array{categoryId: int|null, categoryName: string, amount: int}>
     * }
     */
    public function incomeStatement(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Управленческий отчёт о движении денежных средств (Cash Flow) за период.
     * В текущей модели доходы/расходы трактуются как операционная деятельность,
     * переводы между собственными кошельками не меняют суммарный остаток.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     operating: int,
     *     investing: int,
     *     financing: int,
     *     netChange: int
     * }
     */
    public function cashFlow(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Управленческий баланс (Balance Sheet) на дату.
     * Активы = сумма остатков по всем кошелькам; обязательства в управленческой
     * модели не ведутся (0); капитал = активы.
     *
     * @return array{
     *     asOf: string,
     *     assets: int,
     *     liabilities: int,
     *     equity: int,
     *     wallets: list<array{id: int, name: string, currency: string, balance: int}>
     * }
     */
    public function balanceSheet(DateTimeImmutable $asOf): array;

    /**
     * Дебиторка: задолженность контрагентов перед компанией на дату.
     * Учитываются незакрытые счета kind=receivable (status sent/partially_paid/overdue);
     * сумма — неоплаченный остаток. Просрочено — остаток по счетам с dueAt < asOf.
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>
     * }
     */
    public function receivables(DateTimeImmutable $asOf): array;

    /**
     * Кредиторка: задолженность компании перед контрагентами на дату.
     * Учитываются незакрытые счета kind=payable (status sent/partially_paid/overdue).
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>
     * }
     */
    public function payables(DateTimeImmutable $asOf): array;

    /**
     * Разбивка задолженности ($kind = receivable|payable) по срокам просрочки на дату.
     * Бакеты: 0-30, 31-60, 61-90, 90+ дней просрочки (по dueAt относительно asOf).
     * Непросроченные счета входят в amount, но не попадают ни в один бакет.
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>
     * }
     */
    public function agingReport(DateTimeImmutable $asOf, string $kind): array;
}